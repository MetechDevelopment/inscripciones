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
use DOMElement;
use DOMXPath;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Assert;
use Tests\TestCase;

abstract class DashboardPurchasesTest extends TestCase
{
    use RefreshDatabase;

    protected function productFor(Partner $partner, bool $active = true): Product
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
}

pest()->extend(DashboardPurchasesTest::class);

test('empty dashboard keeps the flux layout at viewport height', function (): void {
    $this->actingAsWebUser(User::factory()->create(['role' => 'admin']))
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSeeHtml('<div id="app" class="min-h-dvh">')
        ->assertSeeHtml('data-flux-sidebar')
        ->assertSeeHtml('data-flux-main');
});

test('dashboard uses inset campaign and product cards without mode or address', function (): void {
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

    $html = $response->getContent();
    Assert::assertIsString($html);
    Assert::assertTrue($html !== '');
    $document = new DOMDocument;
    $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);

    $xpath = new DOMXPath($document);
    foreach (['dashboard-campaigns', 'dashboard-products'] as $label) {
        expect($xpath->evaluate('count(//*[@aria-labelledby="'.$label.'"][@data-flux-card-body-variant="inset"][@data-flux-card-variant="soft"])'))->toBe(1.0);
    }
    expect($xpath->evaluate('count(//*[@aria-labelledby="dashboard-campaigns"]//*[@data-flux-card])'))->toBe(0.0)
        ->and($xpath->evaluate('count(//*[@aria-labelledby="dashboard-campaigns"]/*[@data-flux-card-body])'))->toBe(2.0)
        ->and($xpath->evaluate('count(//*[@aria-labelledby="dashboard-products"]/*[@data-flux-card-body]/*[@data-flux-table-bleed][contains(@class, "pb-2")])'))->toBe(1.0)
        ->and($xpath->evaluate('count(//*[@aria-labelledby="dashboard-payments"][@data-flux-card-body-variant="inset"][@data-flux-card-variant="soft"])'))->toBe(1.0);
});

test('inactive products remain visible on the dashboard with their registration status', function (): void {
    $partner = Partner::query()->where('slug', 'expansion')->sole();
    $product = $this->productFor($partner);
    $product->update(['status' => 'inactive']);

    $this->actingAsWebUser(User::factory()->create(['role' => 'admin']))
        ->get(route('dashboard'))->assertOk()
        ->assertSeeText($product->name)->assertSeeText('Inscripciones API desactivadas');
});

test('dashboard dates and paid prices have their own column', function (): void {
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
        Assert::assertNotFalse($cells);
        expect($cells)->toHaveCount(3);
        $nameCell = $cells->item(0);
        $dateCell = $cells->item(1);
        $reviewCell = $cells->item(2);
        Assert::assertInstanceOf(DOMElement::class, $nameCell);
        Assert::assertInstanceOf(DOMElement::class, $dateCell);
        Assert::assertInstanceOf(DOMElement::class, $reviewCell);
        expect($nameCell->textContent)->not->toContain('EUR')
            ->and($dateCell->textContent)->toContain($endDate->translatedFormat('d M Y · H:i'));
        $productUrl = route('products.show', ['product' => $product, 'from' => 'inicio', 'list_page' => 1]);
        $reviewUrl = route('products.show', ['product' => $product, 'status' => 'new', 'from' => 'inicio', 'list_page' => 1]);
        expect($xpath->evaluate('count(.//a[@href="'.$productUrl.'"][contains(., "'.$product->name.'")])', $nameCell))->toBe(1.0)
            ->and($xpath->evaluate('count(.//a[@href="'.$reviewUrl.'"][contains(., "Sin valorar")])', $reviewCell))->toBe(1.0);
        $badges = $xpath->query('.//*[@data-flux-badge]', $dateCell);
        Assert::assertNotFalse($badges);

        if ($product->is($free)) {
            expect($badges)->toBeEmpty()
                ->and($dateCell->textContent)->not->toContain('EUR');
        } else {
            expect($badges)->toHaveCount(1);
            $badge = $badges->item(0);
            Assert::assertInstanceOf(DOMElement::class, $badge);
            expect(trim($badge->textContent))->toBe('125,50 EUR');
        }
    }
});

test('dashboard search and campaign filters can be cleared after removing mode', function (): void {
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
});

test('recent purchases are distinct limited and scoped by registered campaign', function (): void {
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
    $view = (new DashboardController)->index();
    Assert::assertInstanceOf(View::class, $view);
    $data = $view->getData();

    expect($data['invoices']->modelKeys())->toBe(array_slice(array_reverse($expectedInvoices), 0, 8))
        ->and((int) $data['campaigns']->sole()->paid_checkouts_count)->toBe(11)
        ->and($data['campaigns']->sole()->paid_amount_total)->toEqual(1155)
        ->and($data['dashboardStats']['active_products'])->toBe(2)
        ->and($data['dashboardStats']['recent_payments'])->toBe(8)
        ->and($data['dashboardStats']['recent_revenue'])->toBe('852,00 EUR');
    foreach ($data['invoices'] as $invoice) {
        expect($invoice->relationLoaded('checkout'))->toBeTrue()
            ->and($invoice->checkout->relationLoaded('user'))->toBeTrue()
            ->and($invoice->checkout->relationLoaded('products'))->toBeTrue();
    }

    $response = $this->actingAsWebUser(User::factory()->create(['role' => 'admin']))
        ->get(route('dashboard'))->assertOk();
    $html = $response->getContent();
    Assert::assertIsString($html);
    Assert::assertTrue($html !== '');
    $document = new DOMDocument;
    $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);

    $xpath = new DOMXPath($document);
    expect($xpath->evaluate('count(//*[@aria-labelledby="dashboard-payments"]/*[@data-flux-card-body]/*[@data-flux-table-bleed][contains(@class, "pb-2")])'))->toBe(1.0);
});

test('campaign totals and latest purchases include verified checkouts', function (): void {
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
    expect($campaign->checkouts_count)->toBe(2)
        ->and($campaign->amount)->toEqual(250);

    $view = (new DashboardController)->index();
    Assert::assertInstanceOf(View::class, $view);
    $data = $view->getData();
    expect($data['invoices']->modelKeys())->toBe(array_reverse($expectedInvoices))
        ->and((int) $data['campaigns']->sole()->paid_checkouts_count)->toBe(2)
        ->and($data['campaigns']->sole()->paid_amount_total)->toEqual(250)
        ->and($data['dashboardStats']['recent_payments'])->toBe(2)
        ->and($data['dashboardStats']['recent_revenue'])->toBe('250,00 EUR');

    // Expired campaigns must not leak into latest purchases.
    $db->table('products')->where('id', $productId)->update(['end_date' => now()->subDay()]);
    $view = (new DashboardController)->index();
    Assert::assertInstanceOf(View::class, $view);
    $data = $view->getData();
    expect($data['invoices'])->toBeEmpty();
});
