<?php

namespace Tests\Feature;

use App\Http\Controllers\DashboardController;
use App\Livewire\Dashboard\ProductsTable as DashboardProductsTable;
use App\Models\Address;
use App\Models\Campaign;
use App\Models\Checkout;
use App\Models\Invoice;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Registration;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardPurchasesTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_dashboard_keeps_the_flux_layout_at_viewport_height(): void
    {
        $this->actingAsWebUser(User::factory()->create(['role' => 'admin']))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSeeHtml('<div id="app" class="min-h-dvh">')
            ->assertSeeHtml('data-flux-sidebar')
            ->assertSeeHtml('data-flux-main');
    }

    public function test_dashboard_uses_inset_campaign_and_product_cards_without_mode_or_address(): void
    {
        $partner = Partner::query()->where('slug', 'expansion')->sole();
        $product = $this->productFor($partner);
        $product->forceFill(['mode' => 'presencial', 'place' => 'Dirección que no debe aparecer'])->save();
        $this->productFor($partner);
        $response = $this->actingAsWebUser(User::factory()->create(['role' => 'admin']))
            ->get(route('dashboard'))->assertOk()
            ->assertSeeText('Productos no finalizados')
            ->assertSeeText('Campañas activas')
            ->assertSeeText('Últimos pagos')
            ->assertDontSeeText('Presencial')
            ->assertDontSeeText('Dirección que no debe aparecer')->assertDontSeeText('Modalidad')->assertDontSeeHtml('wire:model.live="mode"');

        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);

        $xpath = new DOMXPath($document);
        foreach (['dashboard-campaigns', 'dashboard-products'] as $label) {
            $this->assertSame(1, $xpath->query('//*[@aria-labelledby="'.$label.'"][@data-flux-card-body-variant="inset"][@data-flux-card-variant="soft"]')->length);
        }
        $this->assertSame(0, $xpath->query('//*[@aria-labelledby="dashboard-campaigns"]//*[@data-flux-card]')->length);
        $this->assertSame(2, $xpath->query('//*[@aria-labelledby="dashboard-campaigns"]/*[@data-flux-card-body]')->length);
        $this->assertSame(1, $xpath->query('//*[@aria-labelledby="dashboard-products"]/*[@data-flux-card-body]/*[@data-flux-table-bleed][contains(@class, "pb-2")]')->length);
        $this->assertSame(1, $xpath->query('//*[@aria-labelledby="dashboard-payments"][@data-flux-card-body-variant="inset"][@data-flux-card-variant="soft"]')->length);
    }

    public function test_inactive_products_remain_visible_on_the_dashboard_with_their_registration_status(): void
    {
        $partner = Partner::query()->where('slug', 'expansion')->sole();
        $product = $this->productFor($partner);
        $product->update(['status' => 'inactive']);

        $this->actingAsWebUser(User::factory()->create(['role' => 'admin']))
            ->get(route('dashboard'))->assertOk()
            ->assertSeeText($product->name)->assertSeeText('Inscripciones API desactivadas');
    }

    public function test_dashboard_dates_and_paid_prices_have_their_own_column(): void
    {
        $partner = Partner::query()->where('slug', 'expansion')->sole();
        $endDate = now()->addDay();
        $free = $this->productFor($partner);
        $free->update(['name' => 'Entrada gratuita', 'price' => 0, 'end_date' => $endDate]);

        $paid = $this->productFor($partner);
        $paid->update(['name' => 'Entrada de pago', 'price' => 125.5, 'end_date' => $endDate]);

        $table = Livewire::actingAs(User::factory()->create(['role' => 'admin']))
            ->test(DashboardProductsTable::class, ['partner' => $partner]);
        $document = new DOMDocument;
        $document->loadHTML('<meta charset="UTF-8">'.$table->html(), LIBXML_NOERROR | LIBXML_NOWARNING);

        $xpath = new DOMXPath($document);

        foreach ([$free, $paid] as $product) {
            $cells = $xpath->query('//tr[td][contains(., "'.$product->name.'")]/td');
            $this->assertSame(3, $cells->length);
            $this->assertStringNotContainsString('EUR', $cells->item(0)->textContent);
            $this->assertStringContainsString($endDate->translatedFormat('d M Y · H:i'), $cells->item(1)->textContent);
            $productUrl = route('products.show', ['product' => $product, 'from' => 'inicio', 'list_page' => 1]);
            $reviewUrl = route('products.show', ['product' => $product, 'status' => 'new', 'from' => 'inicio', 'list_page' => 1]);
            $this->assertSame(1, $xpath->query('.//a[@href="'.$productUrl.'"][contains(., "'.$product->name.'")]', $cells->item(0))->length);
            $this->assertSame(1, $xpath->query('.//a[@href="'.$reviewUrl.'"][contains(., "Sin valorar")]', $cells->item(2))->length);
            $badges = $xpath->query('.//*[@data-flux-badge]', $cells->item(1));

            if ($product->is($free)) {
                $this->assertSame(0, $badges->length);
                $this->assertStringNotContainsString('EUR', $cells->item(1)->textContent);
            } else {
                $this->assertSame(1, $badges->length);
                $this->assertSame('125,50 EUR', trim($badges->item(0)->textContent));
            }
        }
    }

    public function test_dashboard_search_and_campaign_filters_can_be_cleared_after_removing_mode(): void
    {
        $partner = Partner::query()->where('slug', 'expansion')->sole();
        $first = $this->productFor($partner);
        $first->update(['name' => 'Encuentro Finanzas']);

        $second = $this->productFor($partner);
        $second->update(['name' => 'Congreso Salud']);

        Livewire::actingAs(User::factory()->create(['role' => 'admin']))
            ->test(DashboardProductsTable::class, ['partner' => $partner])
            ->assertSee($first->name)->assertSee($second->name)
            ->set('search', 'Finanzas')->assertSee($first->name)->assertDontSee($second->name)
            ->set('search', '')->set('campaign', (string) $second->campaign_id)
            ->assertSee($second->name)->assertDontSee($first->name)
            ->call('clearFilters')->assertSet('search', '')->assertSet('campaign', '')
            ->assertSee($first->name)->assertSee($second->name)
            ->set('search', 'sin-coincidencias')->assertSee('Ningún producto coincide con los filtros.');
    }

    public function test_recent_purchases_are_distinct_limited_and_scoped_by_registered_campaign(): void
    {
        $this->travelTo(now()->startOfSecond());
        $partner = Partner::query()->where('slug', 'expansion')->sole();
        $otherPartner = $partner->replicate();
        $otherPartner->slug = 'telva';
        $otherPartner->save();

        $product = $this->productFor($partner);
        $secondProduct = $product->replicate();
        $secondProduct->product_id = 'second-product';
        $secondProduct->save();

        $oldProduct = $product->replicate();
        $oldProduct->product_id = 'old-product';
        $oldProduct->end_date = now()->subDay();
        $oldProduct->save();

        $expiredProduct = $this->productFor($partner, false);
        $otherProduct = $this->productFor($otherPartner);
        $user = User::factory()->create();
        $address = Address::query()->forceCreate([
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
        $products = [...array_fill(0, 10, $product), $oldProduct, $expiredProduct, $otherProduct];

        foreach ($products as $index => $registeredProduct) {
            $checkout = Checkout::query()->forceCreate([
                'user_id' => $user->id,
                'product_id' => $registeredProduct->is($otherProduct) ? $product->id : $otherProduct->id,
                'amount' => 100 + $index,
                'method' => 'card',
                'token' => 'test-token-'.$index,
                'status' => 'paid',
            ]);

            $registrations = $index === 0
                ? [$registeredProduct, $registeredProduct, $secondProduct]
                : [$registeredProduct, $registeredProduct];
            foreach ($registrations as $registrationProduct) {
                Registration::query()->forceCreate([
                    'user_id' => $user->id,
                    'product_id' => $registrationProduct->id,
                    'checkout_id' => $checkout->id,
                    'status' => 'paid',
                ]);
            }

            $invoice = Invoice::query()->forceCreate([
                'checkout_id' => $checkout->id,
                'address_id' => $address->id,
                'created_at' => now()->addSeconds($index),
            ]);
            if ($index <= 10) {
                $expectedInvoices[] = $invoice->id;
            }
        }

        request()->attributes->set('current_partner', $partner);
        $data = (new DashboardController)->index()->getData();

        $this->assertSame(array_slice(array_reverse($expectedInvoices), 0, 8), $data['invoices']->modelKeys());
        $this->assertSame(11, (int) $data['campaigns']->sole()->paid_checkouts_count);
        $this->assertEquals(1155, $data['campaigns']->sole()->paid_amount_total);
        $this->assertSame(2, $data['dashboardStats']['active_products']);
        $this->assertSame(8, $data['dashboardStats']['recent_payments']);
        $this->assertSame('852,00 EUR', $data['dashboardStats']['recent_revenue']);
        foreach ($data['invoices'] as $invoice) {
            $this->assertTrue($invoice->relationLoaded('checkout'));
            $this->assertTrue($invoice->checkout->relationLoaded('user'));
            $this->assertTrue($invoice->checkout->relationLoaded('products'));
        }

        $response = $this->actingAsWebUser(User::factory()->create(['role' => 'admin']))
            ->get(route('dashboard'))->assertOk();
        $document = new DOMDocument;
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);

        $xpath = new DOMXPath($document);
        $this->assertSame(1, $xpath->query('//*[@aria-labelledby="dashboard-payments"]/*[@data-flux-card-body]/*[@data-flux-table-bleed][contains(@class, "pb-2")]')->length);
    }

    private function productFor(Partner $partner, bool $active = true): Product
    {
        $campaign = Campaign::query()->forceCreate([
            'name' => 'Campaign '.$partner->slug.($active ? ' active' : ' expired'),
            'folder' => 'test',
            'partner_id' => $partner->id,
            'url' => 'https://public.example.test',
            'short_name' => 'Test',
            'conditions' => 'Conditions',
            'legal' => 'Terms',
            'mailer' => 'array',
            'from_address' => 'test@example.test',
            'from_name' => 'Test',
        ]);

        return Product::query()->forceCreate([
            'product_id' => 'test-product-'.$campaign->id,
            'name' => 'Test product',
            'campaign_id' => $campaign->id,
            'start_date' => now()->subDays(2),
            'end_date' => $active ? now()->addDay() : now()->subDay(),
            'status' => 'active',
        ]);
    }

    public function test_campaign_totals_and_latest_purchases_include_verified_checkouts(): void
    {
        $this->app->instance('request', Request::create('https://inscripciones.expansion.com.test'));
        $db = DB::connection('tenant');
        $partnerId = $db->table('partners')->where('slug', 'expansion')->value('id');
        $user = User::factory()->create();
        $campaignId = $db->table('campaigns')->insertGetId([
            'public_id' => strtolower((string) Str::ulid()),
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
            'public_id' => strtolower((string) Str::ulid()),
            'product_id' => 'test-product',
            'name' => 'Active product',
            'campaign_id' => $campaignId,
            'start_date' => now(),
            'end_date' => now()->addDay(),
            'status' => 'active',
        ]);
        $addressId = $db->table('addresses')->insertGetId([
            'public_id' => strtolower((string) Str::ulid()),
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
                'public_id' => strtolower((string) Str::ulid()),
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
                    'public_id' => strtolower((string) Str::ulid()),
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

        $campaign = Campaign::query()->findOrFail($campaignId);
        $this->assertSame(2, $campaign->checkouts_count);
        $this->assertEquals(250, $campaign->amount);

        $data = (new DashboardController)->index()->getData();
        $this->assertSame(array_reverse($expectedInvoices), $data['invoices']->modelKeys());
        $this->assertSame(2, (int) $data['campaigns']->sole()->paid_checkouts_count);
        $this->assertEquals(250, $data['campaigns']->sole()->paid_amount_total);
        $this->assertSame(2, $data['dashboardStats']['recent_payments']);
        $this->assertSame('250,00 EUR', $data['dashboardStats']['recent_revenue']);

        // Expired campaigns must not leak into latest purchases.
        $db->table('products')->where('id', $productId)->update(['end_date' => now()->subDay()]);
        $data = (new DashboardController)->index()->getData();
        $this->assertCount(0, $data['invoices']);
    }
}
