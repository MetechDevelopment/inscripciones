<?php

namespace Tests\Feature;

use App\Livewire\Invoices\Table;
use App\Models\Address;
use App\Models\Campaign;
use App\Models\Checkout;
use App\Models\Invoice;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class LivewireInvoiceTableTest extends TestCase
{
    use RefreshDatabase;

    public function test_both_lists_are_paginated_in_the_database_and_preload_row_relations(): void
    {
        $product = $this->product('Evento Finanzas');
        $oldestPending = $this->invoice($product);
        $oldestBilled = $this->invoice($product, true);
        for ($i = 0; $i < 25; $i++) {
            $this->invoice($product);
            $this->invoice($product, true);
        }
        $actor = User::factory()->create(['role' => 'financial']);

        foreach ([false => $oldestPending, true => $oldestBilled] as $billed => $oldest) {
            DB::connection()->enableQueryLog();
            DB::connection()->flushQueryLog();
            $table = Livewire::actingAs($actor)->test(Table::class, ['billed' => (bool) $billed]);
            $queries = DB::connection()->getQueryLog();
            DB::connection()->disableQueryLog();

            $table->assertViewHas('invoices', function ($invoices): bool {
                $this->assertSame(26, $invoices->total());
                $this->assertCount(25, $invoices);
                foreach ($invoices as $invoice) {
                    $this->assertTrue($invoice->relationLoaded('checkout'));
                    $this->assertTrue($invoice->relationLoaded('address'));
                    $this->assertTrue($invoice->checkout->relationLoaded('user'));
                    $this->assertTrue($invoice->checkout->relationLoaded('products'));
                }

                return true;
            });
            $this->assertLessThanOrEqual(8, count($queries), 'Rendering 25 invoices must not run queries per row.');
            $this->assertTrue(collect($queries)->contains(fn (array $query): bool => str_contains(strtolower($query['query']), 'limit 25')));
            $table->assertDontSee($oldest->checkout->user->email);
            $table->call('gotoPage', 2, $billed ? 'billed-page' : 'pending-page');
            $table->assertSee($oldest->checkout->user->email);
            $table->assertViewHas('invoices', fn ($invoices): bool => $invoices->count() === 1);
        }

        $this->actingAsWebUser($actor)->get(route('invoices.index', ['pending-page' => 2]))
            ->assertOk()
            ->assertSee($oldestPending->checkout->user->email)
            ->assertDontSee($oldestBilled->checkout->user->email);
    }

    public function test_search_finds_records_outside_the_first_page_and_resets_pagination(): void
    {
        $product = $this->product('Congreso Finanzas');
        $match = $this->invoice($product, true);
        $match->forceFill(['number' => 'INV-NEEDLE'])->save();
        $match->checkout->user->update(['name' => 'Ana', 'last_name' => 'Gomez']);
        for ($i = 0; $i < 25; $i++) {
            $this->invoice($product, true);
        }

        $table = Livewire::actingAs(User::factory()->create(['role' => 'financial']))
            ->test(Table::class, ['billed' => true]);
        $table->assertDontSee('INV-NEEDLE');
        $table->call('gotoPage', 2, 'billed-page')->assertSee('INV-NEEDLE');
        foreach (['INV-NEEDLE', $match->checkout->user->email, 'Ana Gomez'] as $term) {
            $table->set('search', $term)->assertSet('paginators.billed-page', 1)->assertSee('INV-NEEDLE');
            $table->assertViewHas('invoices', fn ($invoices): bool => $invoices->total() === 1);
        }
        $table->set('search', 'Congreso Finanzas');
        $table->assertViewHas('invoices', fn ($invoices): bool => $invoices->total() === 26);
        $table->set('search', 'no-such-result')->assertSee('No hay facturas que coincidan con la búsqueda.');
        $table->set('search', '   ');
        $table->assertViewHas('invoices', fn ($invoices): bool => $invoices->total() === 26);
    }

    public function test_page_sizes_are_bounded_and_reset_only_the_correct_paginator(): void
    {
        $product = $this->product('Evento');
        for ($i = 0; $i < 26; $i++) {
            $this->invoice($product);
        }
        $table = Livewire::actingAs(User::factory()->create(['role' => 'admin']))->test(Table::class);
        $table->call('gotoPage', 2, 'pending-page');
        $table->set('perPage', 50)->assertSet('paginators.pending-page', 1);
        $table->assertViewHas('invoices', fn ($invoices): bool => $invoices->count() === 26);
        $table->set('perPage', 100000)->assertStatus(422);
    }

    public function test_pending_eligibility_and_export_are_preserved_while_searching(): void
    {
        $product = $this->product('Evento');
        $eligible = $this->invoice($product);
        $zero = $this->invoice($product);
        $zero->checkout->update(['amount' => 0]);

        $excluded = $this->invoice($product);
        $excluded->update(['to_bill' => false]);

        $numbered = $this->invoice($product);
        $numbered->forceFill(['number' => 'PARTIAL'])->save();
        $this->invoice($product, true);

        $table = Livewire::actingAs(User::factory()->create(['role' => 'financial']))->test(Table::class);
        $table->assertViewHas('invoices', fn ($invoices): bool => $invoices->modelKeys() === [$eligible->id]);
        $table->assertSee('Editar')->assertSee('Generar lote de facturación');
        $table->set('search', 'no-such-result')->assertSee('Generar lote de facturación');

        $billed = Livewire::test(Table::class, ['billed' => true]);
        $billed->assertViewHas('invoices', fn ($invoices): bool => $invoices->total() === 1);
        $billed->assertDontSee('Editar')->assertDontSee('Generar lote de facturación');
    }

    public function test_global_batch_requires_the_previewed_set_and_moves_entries_to_sent(): void
    {
        Storage::fake('local');
        $actor = User::factory()->create(['role' => 'financial']);
        $one = $this->invoice($this->product('Campaña A'));
        $table = Livewire::actingAs($actor)->test(Table::class, ['campaignId' => $one->checkout->products->firstOrFail()->campaign_id]);
        $oldSignature = $table->viewData('batchSignature');
        $two = $this->invoice($this->product('Campaña B'));

        $this->actingAsWebUser($actor)->post(route('invoices.export'), ['batch' => $oldSignature])->assertSessionHas('warning');
        $this->assertNull($one->fresh()->billed_at);
        $table->set('search', $one->checkout->user->email)->assertViewHas('batchCount', 2);
        $batch = $table->viewData('batchSignature');
        $this->post(route('invoices.export'), ['batch' => $batch])->assertDownload();
        $this->assertNotNull($two->fresh()->billed_at);
        $table->set('section', 'sent')->assertSee($one->checkout->user->email)->assertDontSee($two->checkout->user->email);
        $this->post(route('invoices.export'), ['batch' => $batch])->assertSessionHas('warning');
    }

    public function test_campaign_filter_and_billed_date_order_are_preserved(): void
    {
        $first = $this->product('Primera campaña');
        $other = $this->product('Segunda campaña');
        $older = $this->invoice($first, true);
        $older->forceFill(['billed_at' => now()->subDay()])->save();
        $newer = $this->invoice($first, true);
        $foreign = $this->invoice($other, true);

        $table = Livewire::actingAs(User::factory()->create(['role' => 'financial']))
            ->test(Table::class, ['billed' => true, 'campaignId' => $first->campaign_id]);
        $table->assertViewHas('invoices', fn ($invoices): bool => $invoices->modelKeys() === [$newer->id, $older->id]);
        $table->set('search', $foreign->checkout->user->email);
        $table->assertViewHas('invoices', fn ($invoices): bool => $invoices->isEmpty());
    }

    public function test_client_cannot_change_the_campaign_scope(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::actingAs(User::factory()->create(['role' => 'admin']))->test(Table::class)->set('campaignId', 99);
    }

    public function test_client_cannot_change_the_billing_scope(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::actingAs(User::factory()->create(['role' => 'admin']))->test(Table::class)->set('billed', true);
    }

    public function test_search_rechecks_authorization(): void
    {
        $user = User::factory()->create(['role' => 'financial']);
        $table = Livewire::actingAs($user)->test(Table::class);
        $user->update(['role' => 'staff']);
        $table->set('search', 'anything')->assertForbidden();
    }

    public function test_guests_cannot_render_invoices(): void
    {
        Livewire::test(Table::class)->assertForbidden();
    }

    public function test_campaign_query_parameter_is_validated(): void
    {
        $this->actingAsWebUser(User::factory()->create(['role' => 'financial']))
            ->getJson(route('invoices.index', ['campaign' => 'invalid']))
            ->assertUnprocessable()->assertJsonValidationErrors('campaign');
    }

    private function product(string $name): Product
    {
        $campaign = Campaign::query()->forceCreate([
            'name' => $name, 'folder' => fake()->uuid(),
            'partner_id' => Partner::query()->where('slug', 'expansion')->firstOrFail()->id,
            'mailer' => 'smtp', 'from_address' => 'noreply@example.test', 'from_name' => $name,
            'url' => 'https://example.test', 'short_name' => 'TEST', 'conditions' => 'Conditions', 'legal' => 'Legal',
        ]);

        return Product::query()->create([
            'name' => $name, 'product_id' => fake()->uuid(), 'campaign_id' => $campaign->id,
            'price' => 100, 'mode' => 'presencial', 'place' => 'Madrid',
            'start_date' => now()->addDay(), 'end_date' => now()->addDays(2), 'max_quantity' => 0,
        ]);
    }

    private function invoice(Product $product, bool $billed = false): Invoice
    {
        $user = User::factory()->create(['role' => 'customer']);
        $address = Address::query()->forceCreate([
            'user_id' => $user->id, 'name' => $user->full_name, 'tax_type' => 'NIF', 'tax_id' => '12345678Z',
            'street' => 'Calle Test', 'street_number' => '1', 'zip' => '28001',
            'city' => 'Madrid', 'state' => 'Madrid', 'country' => 'ES',
        ]);
        $checkout = Checkout::query()->create([
            'user_id' => $user->id, 'product_id' => $product->id, 'amount' => 100,
            'quantity' => 1, 'method' => 'card', 'token' => fake()->uuid(), 'status' => 'paid',
        ]);
        Registration::query()->create([
            'user_id' => $user->id, 'product_id' => $product->id, 'checkout_id' => $checkout->id,
            'status' => 'paid', 'type' => 'asistente', 'metadata' => [], 'asigned' => false,
        ]);

        return Invoice::query()->forceCreate([
            'checkout_id' => $checkout->id, 'address_id' => $address->id, 'to_bill' => true,
            'number' => $billed ? fake()->unique()->numerify('INV-########') : null,
            'billed_at' => $billed ? now() : null,
        ]);
    }
}
