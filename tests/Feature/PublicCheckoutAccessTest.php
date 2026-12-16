<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Mockery;
use Omnipay\Common\GatewayFactory;
use Omnipay\Common\Message\ResponseInterface;
use Omnipay\Omnipay;
use Tests\CreatesPublicCheckout;
use Tests\TestCase;

abstract class PublicCheckoutAccessTest extends TestCase
{
    use CreatesPublicCheckout;
    use RefreshDatabase;
}

pest()->extend(PublicCheckoutAccessTest::class);

dataset('checkoutOperations', function (): array {
    return [
        'billing page' => ['GET', 'checkouts'],
        'save billing' => ['POST', 'checkouts.update'],
        'payment page' => ['GET', 'checkouts.payment'],
        'card payment' => ['POST', 'checkouts.purchase'],
        'discount' => ['POST', 'deals.store'],
        'payment return' => ['GET', 'tpv.return'],
    ];
});

test('every checkout operation requires the credential of the requested ulid', function (string $method, string $route): void {
    Notification::fake();
    $checkout = $this->publicCheckout();
    $other = $this->publicCheckout();
    foreach ([null, 'incorrect', [], $checkout->public_id, $other->token] as $token) {
        $url = route($route, ['checkout' => $checkout]);
        $this->call($method, $url, ['t' => $token, 'method' => 'transfer', 'code' => 'FREE'])->assertNotFound();
    }
    $this->call($method, route($route, ['checkout' => $checkout->id]), ['t' => $checkout->token])->assertNotFound();
    expect($checkout->fresh()->status)->toBe('accepted');
    $this->assertDatabaseCount('invoices', 0);
    $this->assertDatabaseCount('addresses', 0);
    $this->assertDatabaseCount('deals', 0);
    Notification::assertNothingSent();
})->with('checkoutOperations');

test('completed checkout cannot be modified or paid again even with its credential', function (): void {
    $checkout = $this->publicCheckout();
    foreach (['paid', 'verified', 'pending'] as $status) {
        $checkout->update(['status' => $status]);
        foreach (['checkouts.update', 'checkouts.purchase', 'deals.store'] as $route) {
            $this->post(route($route, ['checkout' => $checkout, 't' => $checkout->token]), $this->publicBillingData())->assertNotFound();
        }
        $this->get(route('checkouts.payment', ['checkout' => $checkout, 't' => $checkout->token]))->assertNotFound();
        expect($checkout->fresh()->status)->toBe($status)
            ->and((float) $checkout->fresh()->amount)->toBe(100.0);
    }
    $this->assertDatabaseCount('invoices', 0);
    $this->assertDatabaseCount('addresses', 0);
});

test('billing pages use public links and credentials and do not leak sequential ids', function (): void {
    $checkout = $this->publicCheckout();
    $address = $checkout->user->addresses()->create($this->publicBillingData());
    $url = route('checkouts', ['checkout' => $checkout, 't' => $checkout->token]);
    $this->get($url)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('Cache-Control', 'no-store, private')->assertSee($checkout->public_id)->assertDontSeeHtml('Compra número: '.$checkout->id.'<')->assertSeeHtml('value="'.$address->public_id.'"')
        ->assertSee(route('checkouts.update', ['checkout' => $checkout, 't' => $checkout->token]));

    $this->post(route('checkouts.update', ['checkout' => $checkout, 't' => $checkout->token]), ['address_id' => $address->public_id])
        ->assertRedirect(route('checkouts.payment', ['checkout' => $checkout, 't' => $checkout->token]));
    $this->get(route('checkouts.payment', ['checkout' => $checkout, 't' => $checkout->token]))->assertOk()
        ->assertSee(route('checkouts.purchase', ['checkout' => $checkout, 't' => $checkout->token]))
        ->assertSee(route('tpv.return', ['checkout' => $checkout, 'method' => 'transfer', 't' => $checkout->token]));
    expect($checkout->fresh()->invoice->address_id)->toBe($address->id);
});

test('billing rejects foreign or numeric addresses without creating an invoice', function (): void {
    $checkout = $this->publicCheckout();
    $own = $checkout->user->addresses()->create($this->publicBillingData());
    $foreign = User::factory()->create()->addresses()->create($this->publicBillingData());
    $url = route('checkouts.update', ['checkout' => $checkout, 't' => $checkout->token]);
    foreach ([$foreign->public_id, $own->id, $foreign->id] as $address) {
        $this->postJson($url, ['address_id' => $address])->assertUnprocessable()->assertJsonValidationErrors('address_id');
    }
    $this->assertDatabaseCount('invoices', 0);
    $this->assertDatabaseCount('addresses', 2);
});

test('new billing data cannot inject another owner or public id', function (): void {
    $checkout = $this->publicCheckout();
    $other = User::factory()->create();
    $this->post(route('checkouts.update', ['checkout' => $checkout, 't' => $checkout->token]), $this->publicBillingData() + [
        'user_id' => $other->id, 'public_id' => $other->public_id,
    ])->assertSessionHasNoErrors()->assertRedirect();
    $address = $checkout->fresh()->invoice->address;
    expect($address->user_id)->toBe($checkout->user_id)
        ->and($address->public_id)->not->toBe($other->public_id);
});

dataset('mismatchedPaymentData', function (): array {
    return [
        'another order' => ['Ds_Order', '000999999999'],
        'different amount' => ['Ds_Amount', '1'],
        'different currency' => ['Ds_Currency', '840'],
        'different merchant' => ['Ds_MerchantCode', '000000000'],
        'different terminal' => ['Ds_Terminal', '2'],
        'missing order' => ['Ds_Order', null],
    ];
});

test('gateway callback cannot pay a checkout with different signed data', function (string $field, ?string $value): void {
    Notification::fake();
    $checkout = $this->publicCheckout();
    $checkout->update(['status' => 'processing']);

    $address = $checkout->user->addresses()->create($this->publicBillingData());
    Invoice::query()->create(['checkout_id' => $checkout->id, 'address_id' => $address->id]);
    $data = [
        'Ds_Order' => sprintf('%012d', $checkout->id), 'Ds_Amount' => '10000', 'Ds_Currency' => '978',
        'Ds_MerchantCode' => $checkout->campaign->partner->merchant_code, 'Ds_Terminal' => '1',
    ];
    $data[$field] = $value;
    $factory = $this->createMock(GatewayFactory::class);
    $gateway = Mockery::mock();
    $paymentRequest = Mockery::mock();
    $paymentResponse = Mockery::mock(ResponseInterface::class);
    $factory->expects($this->once())->method('create')->with('Redsys_Redirect')->willReturn($gateway);
    $gateway->shouldReceive('completePurchase')->once()->andReturn($paymentRequest);
    $paymentRequest->shouldReceive('send')->once()->andReturn($paymentResponse);
    $paymentResponse->shouldReceive('getData')->once()->andReturn($data);
    $paymentResponse->shouldNotReceive('isSuccessful');
    Omnipay::setFactory($factory);

    try {
        $this->post(route('tpv.notify', $checkout), [
            'Ds_MerchantParameters' => 'synthetic local payload', 'Ds_Signature' => 'synthetic local signature',
            'Ds_SignatureVersion' => 'HMAC_SHA256_V1',
        ])->assertNoContent();
    } finally {
        Omnipay::setFactory();
    }
    expect($checkout->fresh()->status)->toBe('processing')
        ->and($checkout->fresh()->tpv)->toBeNull();
    $this->assertDatabaseCount('checkouts', 1);
    Notification::assertNothingSent();
})->with('mismatchedPaymentData');

test('ticket pages and assignment require both public id and secret', function (): void {
    Notification::fake();
    $checkout = $this->publicCheckout();
    $registration = $checkout->registrations()->sole();
    foreach (['tickets.show.checkout', 'tickets.show.registrations'] as $route) {
        $this->get(route($route, ['checkout' => $checkout, 'token' => $checkout->token]))
            ->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
        $this->get(route($route, ['checkout' => $checkout->id, 'token' => $checkout->token]))->assertNotFound();
        $this->get(route($route, ['checkout' => $checkout, 'token' => $checkout->public_id]))->assertNotFound();
    }
    foreach (['tickets.show', 'tickets.assign', 'tickets.update'] as $route) {
        $method = $route === 'tickets.update' ? 'PUT' : 'GET';
        $this->call($method, route($route, ['registration' => $registration, 'id' => $registration->public_id]))->assertNotFound();
        $this->call($method, route($route, ['registration' => $registration->id, 'id' => $registration->unique_id]))->assertNotFound();
    }
    $this->get(route('tickets.show', [$registration, $registration->unique_id]))
        ->assertRedirect(route('tickets.assign', ['registration' => $registration, 'id' => $registration->unique_id]));
    expect(route('tickets.show', [$registration, $registration->unique_id]))->toContain('/tickets/'.$registration->public_id.'/')
        ->and($registration->fresh()->asigned)->toBeFalsy();
});
