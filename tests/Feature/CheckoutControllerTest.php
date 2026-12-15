<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Campaign;
use App\Models\Checkout;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class CheckoutControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_show_renders_billing_without_preuser_when_user_has_no_password(): void
    {
        $checkout = $this->createCheckoutScenario(status: 'accepted', withPassword: false);
        $checkoutUser = $checkout->user()->firstOrFail();

        $response = $this
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('checkouts', [
                'checkout' => $checkout,
                't' => $checkout->token,
            ]));

        $response->assertOk()->assertViewIs('checkouts.show');
        $this->assertNull($checkoutUser->fresh()->password);
        $this->assertGuest();
    }

    public function test_show_returns_not_found_when_token_is_invalid(): void
    {
        $checkout = $this->createCheckoutScenario(status: 'accepted', withPassword: true);

        $response = $this
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('checkouts', [
                'checkout' => $checkout,
                't' => 'invalid-token',
            ]));

        $response->assertNotFound();
    }

    public function test_update_with_address_id_creates_or_updates_invoice_and_redirects_to_payment(): void
    {
        $checkout = $this->createCheckoutScenario(status: 'accepted', withPassword: true);

        $addressId = DB::table('addresses')->insertGetId([
            'public_id' => strtolower((string) Str::ulid()),
            'name' => 'Fiscal Name',
            'tax_type' => 'NIF',
            'tax_id' => '12345678Z',
            'street' => 'Calle Test',
            'street_number' => '10',
            'zip' => '28001',
            'city' => 'Madrid',
            'country' => 'ES',
            'state' => 'Madrid',
            'user_id' => $checkout->user_id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->post(route('checkouts.update', ['checkout' => $checkout, 't' => $checkout->token]), [
                'address_id' => Address::query()->findOrFail($addressId)->public_id,
            ]);

        $response->assertRedirect(route('checkouts.payment', ['checkout' => $checkout, 't' => $checkout->token]));

        $invoice = Invoice::query()->where('checkout_id', $checkout->id)->firstOrFail();
        $this->assertSame($addressId, $invoice->address_id);
    }

    public function test_payment_moves_checkout_from_accepted_to_processing_when_has_products(): void
    {
        $checkout = $this->createCheckoutScenario(status: 'accepted', withPassword: true);
        $this->addBillingData($checkout);

        $response = $this
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('checkouts.payment', ['checkout' => $checkout, 't' => $checkout->token]));

        $response->assertOk();
        $response->assertViewIs('checkouts.payment');

        $checkout->refresh();
        $this->assertSame('processing', $checkout->status);
    }

    public function test_payment_redirects_to_checkout_when_billing_data_is_missing(): void
    {
        $checkout = $this->createCheckoutScenario(status: 'accepted', withPassword: true);

        $response = $this
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('checkouts.payment', ['checkout' => $checkout, 't' => $checkout->token]));

        $response->assertRedirect(route('checkouts', [
            'checkout' => $checkout,
            't' => $checkout->token,
        ]));
        $response->assertSessionHasErrors(['billing']);
    }

    public function test_payment_aborts_when_checkout_has_no_products(): void
    {
        $checkout = $this->createCheckoutScenario(status: 'accepted', withPassword: true);

        Registration::query()->where('checkout_id', $checkout->id)->delete();

        $response = $this
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('checkouts.payment', ['checkout' => $checkout, 't' => $checkout->token]));

        $response->assertNotFound();
    }

    private function addBillingData(Checkout $checkout): void
    {
        $addressId = DB::table('addresses')->insertGetId([
            'public_id' => strtolower((string) Str::ulid()),
            'name' => 'Fiscal Name',
            'tax_type' => 'NIF',
            'tax_id' => '12345678Z',
            'street' => 'Calle Test',
            'street_number' => '10',
            'zip' => '28001',
            'city' => 'Madrid',
            'country' => 'ES',
            'state' => 'Madrid',
            'user_id' => $checkout->user_id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Invoice::query()->create([
            'checkout_id' => $checkout->id,
            'address_id' => $addressId,
        ]);
    }

    private function createCheckoutScenario(string $status, bool $withPassword): Checkout
    {
        $client = Client::query()->create([
            'name' => 'Unidad Editorial',
            'slug' => 'unidadeditorial',
        ]);

        $now = now();

        $partnerId = DB::table('partners')->insertGetId([
            'name' => 'Expansion',
            'image' => 'logo.svg',
            'merchant_code' => '999008881',
            'merchant_key' => 'testkey',
            'corporation' => 'UE',
            'legal' => 'Legal text',
            'slug' => 'expansion',
            'privacy' => 'Privacy text',
            'legal_name' => 'Unidad Editorial SA',
            'bank_name' => 'Bank',
            'bank_account' => '12345678',
            'iban' => 'ES7620770024003102575766',
            'bic' => 'CAHMESMMXXX',
            'cookies' => null,
            'client_id' => $client->id,
            'url' => 'expansion.com.test',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $partner = Partner::query()->findOrFail($partnerId);

        $campaignId = DB::table('campaigns')->insertGetId([
            'public_id' => strtolower((string) Str::ulid()),
            'name' => 'Campaign',
            'folder' => 'campaign',
            'image' => null,
            'partner_id' => $partner->id,
            'mailer' => 'smtp',
            'from_address' => 'noreply@example.com',
            'from_name' => 'Campaign',
            'url' => 'https://inscripciones.expansion.com.test',
            'short_name' => 'CMP',
            'conditions' => 'Condiciones',
            'legal' => 'Legal',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $campaign = Campaign::query()->findOrFail($campaignId);

        $product = Product::query()->create([
            'product_id' => 'SKU-001',
            'name' => 'Evento',
            'description' => 'Desc',
            'price' => 120,
            'mode' => 'presencial',
            'place' => 'Madrid',
            'start_date' => now()->addDays(5),
            'end_date' => now()->addDays(6),
            'campaign_id' => $campaign->id,
            'first_action' => null,
            'max_quantity' => 0,
        ]);

        $user = User::factory()->create([
            'role' => 'customer',
            'password' => $withPassword ? Hash::make('password') : null,
        ]);

        $checkout = Checkout::query()->create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'amount' => 120,
            'quantity' => 1,
            'method' => 'card',
            'token' => 'checkout-token-'.$status.'-'.($withPassword ? 'pass' : 'nopass'),
            'status' => $status,
            'tpv' => null,
        ]);

        Registration::query()->create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'checkout_id' => $checkout->id,
            'status' => 'new',
            'type' => 'asistente',
            'metadata' => [],
            'promo' => null,
            'asigned' => false,
        ]);

        return $checkout;
    }
}
