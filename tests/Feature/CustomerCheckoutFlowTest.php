<?php

namespace Tests\Feature;

use App\Models\Checkout;
use App\Models\Product;
use App\Models\Registration;
use App\Models\User;
use App\Notifications\CheckoutPaid;
use App\Notifications\RegistrationAsigned;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Mockery;
use Omnipay\Common\GatewayFactory;
use Omnipay\Common\Message\RedirectResponseInterface;
use Omnipay\Common\Message\ResponseInterface;
use Omnipay\Omnipay;
use PHPUnit\Framework\Assert;
use Tests\TestCase;

abstract class CustomerCheckoutFlowTest extends TestCase
{
    use DatabaseTransactions;

    /** @return array{Checkout, User, Registration} */
    protected function checkout(): array
    {
        $partner = DB::table('partners')->where('slug', 'expansion')->first();
        DB::table('clients')->where('id', $partner->client_id)->update(['slug' => 'unidadeditorial']);
        $campaignId = DB::table('campaigns')->insertGetId([
            'public_id' => strtolower((string) Str::ulid()),
            'name' => 'Customer checkout fixture',
            'folder' => 'luxury',
            'partner_id' => $partner->id,
            'mailer' => 'array',
            'from_address' => 'events@example.test',
            'from_name' => 'Test event',
            'url' => 'https://example.test',
            'short_name' => 'Test',
            'conditions' => 'Test conditions',
            'legal' => 'Test legal',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $product = Product::query()->create([
            'campaign_id' => $campaignId,
            'product_id' => (string) Str::uuid(),
            'name' => 'Test event',
            'price' => 100,
            'start_date' => now()->addDay(),
            'end_date' => now()->addDays(2),
        ]);
        $user = User::factory()->create(['role' => 'customer', 'password' => null, 'last_name' => 'Buyer']);
        $checkout = Checkout::query()->create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'amount' => 100,
            'method' => 'test',
            'token' => (string) Str::uuid(),
            'status' => 'accepted',
            'quantity' => 1,
        ]);
        $registration = Registration::query()->create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'checkout_id' => $checkout->id,
            'status' => 'accepted',
        ]);

        return [$checkout, $user, $registration];
    }

    /** @return array{name: string, tax_type: string, tax_id: string, street: string, street_number: string, zip: string, city: string, state: string, country: string} */
    protected function billing(): array
    {
        return [
            'name' => 'Different Payer Ltd',
            'tax_type' => 'NIF',
            'tax_id' => '12345678Z',
            'street' => 'Test street',
            'street_number' => '1',
            'zip' => '28001',
            'city' => 'Madrid',
            'state' => 'Madrid',
            'country' => 'ES',
        ];
    }

    protected function assertNoAccountInputs(string $html): void
    {
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new DOMXPath($document);

        expect($xpath->evaluate('count(//input[@type="password" or @name="password" or @name="email" or @name="last_name" or @name="advertising"])'))->toBe(0.0);
    }
}

pest()->extend(CustomerCheckoutFlowTest::class);

test('customer without password goes straight to billing', function (): void {
    [$checkout, $user] = $this->checkout();
    $original = $user->fresh()->getAttributes();

    $response = $this->get(route('checkouts', ['checkout' => $checkout, 't' => $checkout->token]))
        ->assertOk()->assertViewIs('checkouts.show')->assertSee('Datos de facturación');

    $html = $response->getContent();
    Assert::assertIsString($html);
    $this->assertNoAccountInputs($html);
    $this->assertGuest();
    expect($user->fresh()->getAttributes())->toBe($original);
});

test('completed and pending links show the status only with the correct token', function (): void {
    [$checkout] = $this->checkout();
    foreach (['paid' => 'Tu compra ya está pagada', 'pending' => 'Tu pago está pendiente'] as $status => $label) {
        $checkout->update(['status' => $status, 'method' => 'transfer']);
        $this->get(route('checkouts', ['checkout' => $checkout, 't' => $checkout->token]))
            ->assertOk()->assertSee($label)->assertDontSee('Proceder al pago');
        $this->get(route('checkouts', ['checkout' => $checkout, 't' => 'incorrecto']))->assertNotFound();
    }
});

test('invalid checkout token does not show billing', function (): void {
    [$checkout] = $this->checkout();

    $this->get(route('checkouts', ['checkout' => $checkout, 't' => 'invalid-token']))->assertNotFound();
});

test('billing allows a different payer without changing user data', function (): void {
    [$checkout, $user] = $this->checkout();
    $original = $user->fresh()->getAttributes();

    $this->post(route('checkouts.update', ['checkout' => $checkout, 't' => $checkout->token]), $this->billing())
        ->assertSessionHasNoErrors()->assertRedirect(route('checkouts.payment', ['checkout' => $checkout, 't' => $checkout->token]));

    $invoice = $checkout->fresh()->invoice;
    expect($invoice->address->name)->toBe('Different Payer Ltd')
        ->and($invoice->address->user_id)->toBe($user->id)
        ->and($user->fresh()->getAttributes())->toBe($original);

    $this->get(route('checkouts.payment', ['checkout' => $checkout, 't' => $checkout->token]))->assertOk()->assertViewIs('checkouts.payment');
    expect($checkout->fresh()->status)->toBe('processing');
    $this->assertGuest();
});

test('customer can reuse an existing billing address without a password', function (): void {
    [$checkout, $user] = $this->checkout();
    $address = $user->addresses()->create($this->billing());
    $original = $user->fresh()->getAttributes();

    $this->post(route('checkouts.update', ['checkout' => $checkout, 't' => $checkout->token]), ['address_id' => $address->public_id])
        ->assertSessionHasNoErrors()->assertRedirect(route('checkouts.payment', ['checkout' => $checkout, 't' => $checkout->token]));

    expect($checkout->fresh()->invoice->address_id)->toBe($address->id)
        ->and($user->addresses()->count())->toBe(1)
        ->and($user->fresh()->getAttributes())->toBe($original);
});

test('positive checkout still requires billing before payment', function (): void {
    [$checkout] = $this->checkout();

    $this->get(route('checkouts.payment', ['checkout' => $checkout, 't' => $checkout->token]))->assertRedirect(route('checkouts', [
        'checkout' => $checkout, 't' => $checkout->token,
    ]))->assertSessionHasErrors('billing');

    expect($checkout->fresh()->status)->toBe('accepted');
});

test('gateway preparation does not send customer credentials or profile data', function (): void {
    [$checkout] = $this->checkout();
    $this->post(route('checkouts.update', ['checkout' => $checkout, 't' => $checkout->token]), $this->billing())->assertRedirect();
    $this->get(route('checkouts.payment', ['checkout' => $checkout, 't' => $checkout->token]))->assertOk();

    /** @var GatewayFactory&Mockery\MockInterface $factory */
    $factory = Mockery::mock(GatewayFactory::class);
    $gateway = Mockery::mock();
    $paymentRequest = Mockery::mock();
    $paymentResponse = Mockery::mock(RedirectResponseInterface::class);
    $factory->shouldReceive('create')->once()->with('Redsys_Redirect')->andReturn($gateway);
    $gateway->shouldReceive('purchase')->once()->with(Mockery::on(function (array $parameters) use ($checkout): true {
        expect($parameters['amount'])->toEqual($checkout->amount)
            ->and($parameters['currency'])->toBe('EUR')
            ->and($parameters['transactionId'])->toBe(sprintf('%012d', $checkout->id));
        foreach (['password', 'email', 'name', 'last_name', 'tax_id', 'phone'] as $field) {
            expect($parameters)->not->toHaveKey($field);
        }

        return true;
    }))->andReturn($paymentRequest);
    $paymentRequest->shouldReceive('send')->once()->andReturn($paymentResponse);
    $paymentResponse->shouldReceive('redirect')->once();
    Omnipay::setFactory($factory);

    try {
        $this->post(route('checkouts.purchase', ['checkout' => $checkout, 't' => $checkout->token]))->assertOk();
    } finally {
        Omnipay::setFactory();
    }
});

test('successful simulated gateway callback marks billed checkout paid', function (): void {
    Notification::fake();
    [$checkout, $user, $registration] = $this->checkout();
    $this->post(route('checkouts.update', ['checkout' => $checkout, 't' => $checkout->token]), $this->billing())->assertRedirect();
    $this->get(route('checkouts.payment', ['checkout' => $checkout, 't' => $checkout->token]))->assertOk();

    /** @var GatewayFactory&Mockery\MockInterface $factory */
    $factory = Mockery::mock(GatewayFactory::class);
    $gateway = Mockery::mock();
    $paymentRequest = Mockery::mock();
    $paymentResponse = Mockery::mock(ResponseInterface::class);
    $factory->shouldReceive('create')->once()->with('Redsys_Redirect')->andReturn($gateway);
    $gateway->shouldReceive('completePurchase')->once()->andReturn($paymentRequest);
    $paymentRequest->shouldReceive('send')->once()->andReturn($paymentResponse);
    $paymentResponse->shouldReceive('getData')->once()->andReturn([
        'Ds_Order' => sprintf('%012d', $checkout->id), 'Ds_Amount' => '10000', 'Ds_Currency' => '978',
        'Ds_MerchantCode' => $checkout->campaign->partner->merchant_code, 'Ds_Terminal' => '1',
    ]);
    $paymentResponse->shouldReceive('isSuccessful')->twice()->andReturnTrue();
    $paymentResponse->shouldReceive('getMessage')->twice()->andReturn('synthetic local response');
    Omnipay::setFactory($factory);

    try {
        $this->post(route('tpv.notify', $checkout), [
            'Ds_MerchantParameters' => 'synthetic local payload',
            'Ds_Signature' => 'synthetic local signature',
            'Ds_SignatureVersion' => 'HMAC_SHA256_V1',
        ])->assertNoContent();
    } finally {
        Omnipay::setFactory();
    }

    expect($checkout->fresh()->status)->toBe('paid')
        ->and($registration->fresh()->status)->toBe('paid')
        ->and($user->fresh()->password)->toBeNull();
    Notification::assertSentTo($user, CheckoutPaid::class);
});

test('ticket assignment creates customer without credentials', function (): void {
    Notification::fake();
    [, , $registration] = $this->checkout();

    $this->put(route('tickets.update', ['registration' => $registration, 'id' => $registration->unique_id]), [
        'name' => 'New Attendee',
        'last_name' => 'Assignment',
        'email' => 'new-attendee@example.test',
        'role' => 'superadmin',
        'password' => 'ignored-password',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $user = User::query()->where('email', 'new-attendee@example.test')->firstOrFail();
    expect($user->role)->toBe('customer')
        ->and($user->password)->toBeNull()
        ->and($registration->fresh()->user_id)->toBe($user->id);
    Notification::assertSentTo($user, RegistrationAsigned::class);
});

test('ticket assignment preserves existing customer credentials', function (): void {
    Notification::fake();
    [, , $registration] = $this->checkout();
    $user = User::factory()->create(['role' => 'customer']);
    $originalHash = $user->password;

    $this->put(route('tickets.update', ['registration' => $registration, 'id' => $registration->unique_id]), [
        'name' => 'Existing',
        'last_name' => 'Attendee',
        'email' => $user->email,
        'password' => 'ignored-password',
        'role' => 'superadmin',
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect($user->fresh()->role)->toBe('customer')
        ->and($user->fresh()->password)->toBe($originalHash)
        ->and($registration->fresh()->user_id)->toBe($user->id);
});

test('ticket assignment accepts internal accounts without modifying them', function (string $role): void {
    Notification::fake();
    [, , $registration] = $this->checkout();
    $user = User::factory()->create(['role' => $role]);
    $originalUser = $user->fresh()->getAttributes();

    $this->put(route('tickets.update', ['registration' => $registration, 'id' => $registration->unique_id]), [
        'name' => 'Injected',
        'last_name' => 'Attendee',
        'email' => $user->email,
        'password' => 'injected-password',
        'role' => 'customer',
        'advertising' => true,
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect($user->fresh()->getAttributes())->toBe($originalUser)
        ->and($registration->fresh()->user_id)->toBe($user->id)
        ->and($registration->fresh()->asigned)->toBeTruthy();
    Notification::assertSentTo($user, RegistrationAsigned::class);
})->with('internalBuyers');

test('internal buyers can reach billing without changing their account', function (string $role): void {
    [$checkout, $user] = $this->checkout();
    $user->update(['role' => $role, 'password' => bcrypt('test-password')]);
    $originalUser = $user->fresh()->getAttributes();

    $this->get(route('checkouts', ['checkout' => $checkout, 't' => $checkout->token]))
        ->assertOk()->assertViewIs('checkouts.show');
    $this->post(route('checkouts.update', ['checkout' => $checkout, 't' => $checkout->token]), $this->billing())
        ->assertSessionHasNoErrors()->assertRedirect(route('checkouts.payment', ['checkout' => $checkout, 't' => $checkout->token]));

    expect($user->fresh()->getAttributes())->toBe($originalUser)
        ->and($checkout->fresh()->invoice->address->name)->toBe('Different Payer Ltd');
    $this->assertGuest();
})->with('internalBuyers');

dataset('internalBuyers', function (): array {
    return [['admin'], ['superadmin'], ['financial'], ['staff']];
});
