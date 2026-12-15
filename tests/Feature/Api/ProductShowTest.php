<?php

namespace Tests\Feature\Api;

use App\Models\Campaign;
use App\Models\Checkout;
use App\Models\Client;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_show_is_removed_without_filters(): void
    {
        [$product] = $this->createProductWithRegistrations();

        $response = $this
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->getJson(sprintf('/api/v1/products/%s', $product->public_id));

        $response->assertNotFound()->assertJsonMissingPath('product')->assertJsonMissingPath('registrations');
    }

    public function test_show_is_removed_with_type_and_metadata_filters(): void
    {
        [$product] = $this->createProductWithRegistrations();

        $response = $this
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->getJson(sprintf(
                '/api/v1/products/%s?filter[type]=vip&filter[metadata]=mesa,1',
                $product->public_id,
            ));

        $response->assertNotFound()->assertJsonMissingPath('registrations');
    }

    public function test_show_is_removed_with_unknown_filter_keys(): void
    {
        [$product] = $this->createProductWithRegistrations();

        $response = $this
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->getJson(sprintf('/api/v1/products/%s?filter[unknown]=value', $product->public_id));

        $response->assertNotFound();
    }

    /**
     * @return array{0: Product, 1: User}
     */
    private function createProductWithRegistrations(): array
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
            'url' => 'inscripciones.expansion.com.test',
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
            'product_id' => 'SKU-API-001',
            'name' => 'Evento API',
            'description' => 'Desc',
            'price' => 50,
            'mode' => 'presencial',
            'place' => 'Madrid',
            'start_date' => now()->addDays(5),
            'end_date' => now()->addDays(6),
            'campaign_id' => $campaign->id,
            'first_action' => null,
            'max_quantity' => 0,
        ]);

        $user = User::factory()->create([
            'email' => 'attendee@example.com',
            'role' => 'customer',
        ]);

        $paidVipCheckout = Checkout::query()->create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'amount' => 50,
            'quantity' => 1,
            'method' => 'card',
            'token' => 'checkout-paid-vip',
            'status' => 'paid',
            'tpv' => null,
        ]);

        Registration::query()->create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'checkout_id' => $paidVipCheckout->id,
            'status' => 'paid',
            'type' => 'vip',
            'metadata' => ['mesa' => '1'],
            'promo' => 'PROMO1',
            'asigned' => false,
        ]);

        $paidGuestCheckout = Checkout::query()->create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'amount' => 60,
            'quantity' => 1,
            'method' => 'card',
            'token' => 'checkout-paid-guest',
            'status' => 'paid',
            'tpv' => null,
        ]);

        Registration::query()->create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'checkout_id' => $paidGuestCheckout->id,
            'status' => 'paid',
            'type' => 'guest',
            'metadata' => ['mesa' => '2'],
            'promo' => null,
            'asigned' => false,
        ]);

        $pendingCheckout = Checkout::query()->create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'amount' => 70,
            'quantity' => 1,
            'method' => 'card',
            'token' => 'checkout-pending',
            'status' => 'pending',
            'tpv' => null,
        ]);

        Registration::query()->create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'checkout_id' => $pendingCheckout->id,
            'status' => 'pending',
            'type' => 'vip',
            'metadata' => ['mesa' => '1'],
            'promo' => null,
            'asigned' => false,
        ]);

        return [$product, $user];
    }
}
