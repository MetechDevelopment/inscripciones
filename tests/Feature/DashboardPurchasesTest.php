<?php

namespace Tests\Feature;

use App\Http\Controllers\DashboardController;
use App\Models\Campaign;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardPurchasesTest extends TestCase
{
    use RefreshDatabase;

    public function test_campaign_totals_and_latest_purchases_include_verified_checkouts(): void
    {
        $this->app->instance('request', Request::create('https://inscripciones.expansion.com.test'));
        $db = DB::connection('tenant');
        $partnerId = $db->table('partners')->where('slug', 'expansion')->value('id');
        $user = User::factory()->create();
        $campaignId = $db->table('campaigns')->insertGetId([
            'name' => 'Active campaign',
            'folder' => 'test',
            'partner_id' => $partnerId,
            'url' => 'https://inscripciones.expansion.com.test',
            'short_name' => 'Test campaign',
            'conditions' => 'Test conditions',
            'legal' => 'Test terms',
            'mailer' => 'array',
            'from_address' => 'test@example.com',
            'from_name' => 'Test',
        ]);
        $productId = $db->table('products')->insertGetId([
            'product_id' => 'test-product',
            'name' => 'Active product',
            'campaign_id' => $campaignId,
            'start_date' => now(),
            'end_date' => now()->addDay(),
            'status' => 'active',
        ]);
        $addressId = $db->table('addresses')->insertGetId([
            'user_id' => $user->id,
            'name' => 'Test payer',
            'tax_id' => '12345678Z',
            'street' => 'Test street',
            'street_number' => '1',
            'zip' => '28001',
            'city' => 'Madrid',
            'state' => 'Madrid',
            'country' => 'ES',
        ]);

        $expectedInvoices = [];
        foreach ([
            ['paid', 100],
            ['verified', 150],
            ['pending', 200],
            ['processing', 250],
            ['cancelled', 300],
            ['verified', 0],
        ] as $index => [$status, $amount]) {
            $checkoutId = $db->table('checkouts')->insertGetId([
                'user_id' => $user->id,
                'product_id' => $productId,
                'amount' => $amount,
                'method' => 'card',
                'token' => 'test-token',
                'status' => $status,
            ]);
            // Two registrations must still count as just one purchase.
            foreach ([1, 2] as $registration) {
                $db->table('registrations')->insert([
                    'user_id' => $user->id,
                    'product_id' => $productId,
                    'checkout_id' => $checkoutId,
                    'unique_id' => "test-{$index}-{$registration}",
                    'status' => $status,
                ]);
            }
            $invoiceId = $db->table('invoices')->insertGetId([
                'checkout_id' => $checkoutId,
                'address_id' => $addressId,
                'created_at' => now()->addSeconds($index),
            ]);
            if ($index < 2) {
                $expectedInvoices[] = $invoiceId;
            }
        }

        $campaign = Campaign::findOrFail($campaignId);
        $this->assertSame(2, $campaign->checkouts_count);
        $this->assertEquals(250, $campaign->amount);

        $data = (new DashboardController())->index()->getData();
        $this->assertSame(array_reverse($expectedInvoices), $data['invoices']->modelKeys());

        // Expired campaigns must not leak into latest purchases.
        $db->table('products')->where('id', $productId)->update(['end_date' => now()->subDay()]);
        $data = (new DashboardController())->index()->getData();
        $this->assertCount(0, $data['invoices']);
    }
}
