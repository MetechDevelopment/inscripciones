<?php

declare(strict_types=1);

namespace Tests\Feature;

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

class DealControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_redirects_to_tpv_return_when_discount_leaves_amount_zero(): void
    {
        [$checkout, $product, $campaign] = $this->createCheckoutScenario(status: 'new', amount: 120);

        DB::table('discounts')->insert([
            'code' => 'FULLFREE',
            'uses' => 0,
            'discountable_type' => Campaign::class,
            'discountable_id' => $campaign->id,
            'value' => 120,
            'type' => 'fixed',
            'concept' => null,
            'automatic' => false,
            'cumulable' => false,
            'min_amount' => 0,
            'min_quantity' => 0,
            'due_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->post(route('deals.store', ['checkout' => $checkout, 't' => $checkout->token]), [
                'code' => 'FULLFREE',
            ]);

        $response->assertRedirect(route('tpv.return', ['checkout' => $checkout, 't' => $checkout->token]));

        $checkout->refresh();
        $this->assertSame(0.0, (float) $checkout->amount);
    }

    /**
     * @return array{0: Checkout, 1: Product, 2: Campaign}
     */
    private function createCheckoutScenario(string $status, float $amount): array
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
            'product_id' => 'SKU-DEAL-001',
            'name' => 'Evento',
            'description' => 'Desc',
            'price' => $amount,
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
        ]);

        $checkout = Checkout::query()->create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'amount' => $amount,
            'quantity' => 1,
            'method' => 'card',
            'token' => 'deal-token-'.$status,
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

        return [$checkout, $product, $campaign];
    }
}
