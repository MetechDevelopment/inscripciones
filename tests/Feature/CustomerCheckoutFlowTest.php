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
use Omnipay\Omnipay;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CustomerCheckoutFlowTest extends TestCase
{
    use DatabaseTransactions;

    public function test_customer_without_password_goes_straight_to_billing(): void
    {
        [$checkout, $user] = $this->checkout();
        $original = $user->fresh()->getAttributes();

        $response = $this->get(route('checkouts', ['checkout' => $checkout, 't' => $checkout->token]))
            ->assertOk()->assertViewIs('checkouts.show')->assertSee('Datos de facturación');

        $this->assertNoAccountInputs($response->getContent());
        $this->assertGuest();
        $this->assertSame($original, $user->fresh()->getAttributes());
    }

    public function test_completed_and_pending_links_show_the_status_only_with_the_correct_token(): void
    {
        [$checkout] = $this->checkout();
        foreach (['paid' => 'Tu compra ya está pagada', 'pending' => 'Tu pago está pendiente'] as $status => $label) {
            $checkout->update(['status' => $status, 'method' => 'transfer']);
            $this->get(route('checkouts', ['checkout' => $checkout, 't' => $checkout->token]))
                ->assertOk()->assertSee($label)->assertDontSee('Proceder al pago');
            $this->get(route('checkouts', ['checkout' => $checkout, 't' => 'incorrecto']))->assertNotFound();
        }
    }

    public function test_invalid_checkout_token_does_not_show_billing(): void
    {
        [$checkout] = $this->checkout();

        $this->get(route('checkouts', ['checkout' => $checkout, 't' => 'invalid-token']))->assertNotFound();
    }

    public function test_billing_allows_a_different_payer_without_changing_user_data(): void
    {
        [$checkout, $user] = $this->checkout();
        $original = $user->fresh()->getAttributes();

        $this->post(route('checkouts.update', ['checkout' => $checkout, 't' => $checkout->token]), $this->billing())
            ->assertSessionHasNoErrors()->assertRedirect(route('checkouts.payment', ['checkout' => $checkout, 't' => $checkout->token]));

        $invoice = $checkout->fresh()->invoice;
        $this->assertSame('Different Payer Ltd', $invoice->address->name);
        $this->assertSame($user->id, $invoice->address->user_id);
        $this->assertSame($original, $user->fresh()->getAttributes());

        $this->get(route('checkouts.payment', ['checkout' => $checkout, 't' => $checkout->token]))->assertOk()->assertViewIs('checkouts.payment');
        $this->assertSame('processing', $checkout->fresh()->status);
        $this->assertGuest();
    }

    public function test_customer_can_reuse_an_existing_billing_address_without_a_password(): void
    {
        [$checkout, $user] = $this->checkout();
        $address = $user->addresses()->create($this->billing());
        $original = $user->fresh()->getAttributes();

        $this->post(route('checkouts.update', ['checkout' => $checkout, 't' => $checkout->token]), ['address_id' => $address->public_id])
            ->assertSessionHasNoErrors()->assertRedirect(route('checkouts.payment', ['checkout' => $checkout, 't' => $checkout->token]));

        $this->assertSame($address->id, $checkout->fresh()->invoice->address_id);
        $this->assertSame(1, $user->addresses()->count());
        $this->assertSame($original, $user->fresh()->getAttributes());
    }

    public function test_positive_checkout_still_requires_billing_before_payment(): void
    {
        [$checkout] = $this->checkout();

        $this->get(route('checkouts.payment', ['checkout' => $checkout, 't' => $checkout->token]))->assertRedirect(route('checkouts', [
            'checkout' => $checkout, 't' => $checkout->token,
        ]))->assertSessionHasErrors('billing');

        $this->assertSame('accepted', $checkout->fresh()->status);
    }

    public function test_gateway_preparation_does_not_send_customer_credentials_or_profile_data(): void
    {
        [$checkout] = $this->checkout();
        $this->post(route('checkouts.update', ['checkout' => $checkout, 't' => $checkout->token]), $this->billing())->assertRedirect();
        $this->get(route('checkouts.payment', ['checkout' => $checkout, 't' => $checkout->token]))->assertOk();

        /** @var GatewayFactory&Mockery\MockInterface $factory */
        $factory = Mockery::mock(GatewayFactory::class);
        $gateway = Mockery::mock();
        $paymentRequest = Mockery::mock();
        $paymentResponse = Mockery::mock();
        $factory->shouldReceive('create')->once()->with('Redsys_Redirect')->andReturn($gateway);
        $gateway->shouldReceive('purchase')->once()->with(Mockery::on(function (array $parameters) use ($checkout): true {
            $this->assertEquals($checkout->amount, $parameters['amount']);
            $this->assertSame('EUR', $parameters['currency']);
            $this->assertSame(sprintf('%012d', $checkout->id), $parameters['transactionId']);
            foreach (['password', 'email', 'name', 'last_name', 'tax_id', 'phone'] as $field) {
                $this->assertArrayNotHasKey($field, $parameters);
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
    }

    public function test_successful_simulated_gateway_callback_marks_billed_checkout_paid(): void
    {
        Notification::fake();
        [$checkout, $user, $registration] = $this->checkout();
        $this->post(route('checkouts.update', ['checkout' => $checkout, 't' => $checkout->token]), $this->billing())->assertRedirect();
        $this->get(route('checkouts.payment', ['checkout' => $checkout, 't' => $checkout->token]))->assertOk();

        /** @var GatewayFactory&Mockery\MockInterface $factory */
        $factory = Mockery::mock(GatewayFactory::class);
        $gateway = Mockery::mock();
        $paymentRequest = Mockery::mock();
        $paymentResponse = Mockery::mock();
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

        $this->assertSame('paid', $checkout->fresh()->status);
        $this->assertSame('paid', $registration->fresh()->status);
        $this->assertNull($user->fresh()->password);
        Notification::assertSentTo($user, CheckoutPaid::class);
    }

    public function test_ticket_assignment_creates_customer_without_credentials(): void
    {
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
        $this->assertSame('customer', $user->role);
        $this->assertNull($user->password);
        $this->assertSame($user->id, $registration->fresh()->user_id);
        Notification::assertSentTo($user, RegistrationAsigned::class);
    }

    public function test_ticket_assignment_preserves_existing_customer_credentials(): void
    {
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

        $this->assertSame('customer', $user->fresh()->role);
        $this->assertSame($originalHash, $user->fresh()->password);
        $this->assertSame($user->id, $registration->fresh()->user_id);
    }

    #[DataProvider('internalBuyers')]
    public function test_ticket_assignment_accepts_internal_accounts_without_modifying_them(string $role): void
    {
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

        $this->assertSame($originalUser, $user->fresh()->getAttributes());
        $this->assertSame($user->id, $registration->fresh()->user_id);
        $this->assertTrue((bool) $registration->fresh()->asigned);
        Notification::assertSentTo($user, RegistrationAsigned::class);
    }

    #[DataProvider('internalBuyers')]
    public function test_internal_buyers_can_reach_billing_without_changing_their_account(string $role): void
    {
        [$checkout, $user] = $this->checkout();
        $user->update(['role' => $role, 'password' => bcrypt('test-password')]);
        $originalUser = $user->fresh()->getAttributes();

        $this->get(route('checkouts', ['checkout' => $checkout, 't' => $checkout->token]))
            ->assertOk()->assertViewIs('checkouts.show');
        $this->post(route('checkouts.update', ['checkout' => $checkout, 't' => $checkout->token]), $this->billing())
            ->assertSessionHasNoErrors()->assertRedirect(route('checkouts.payment', ['checkout' => $checkout, 't' => $checkout->token]));

        $this->assertSame($originalUser, $user->fresh()->getAttributes());
        $this->assertSame('Different Payer Ltd', $checkout->fresh()->invoice->address->name);
        $this->assertGuest();
    }

    public static function internalBuyers(): array
    {
        return [['admin'], ['superadmin'], ['financial'], ['staff']];
    }

    private function checkout(): array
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

    private function billing(): array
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

    private function assertNoAccountInputs(string $html): void
    {
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new DOMXPath($document);

        $this->assertSame(0, $xpath->query('//input[@type="password" or @name="password" or @name="email" or @name="last_name" or @name="advertising"]')->length);
    }
}
