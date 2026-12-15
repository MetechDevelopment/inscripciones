<?php

namespace Tests\Feature;

use App\Livewire\Campaigns\Table as CampaignsTable;
use App\Livewire\Products\Table as ProductsTable;
use App\Livewire\Users\Table as UsersTable;
use App\Models\Campaign;
use App\Models\Partner;
use App\Models\Product;
use App\Models\User;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BackofficeSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_pages_mount_searchable_components(): void
    {
        $this->actingAsWebUser(User::factory()->create(['role' => 'admin']));

        foreach (['users', 'campaigns', 'products'] as $route) {
            $this->get(route($route.'.index'))->assertOk()
                ->assertSeeHtml('data-flux-table')
                ->assertSeeHtml('wire:model.live.debounce.300ms="search"');
        }
    }

    #[DataProvider('userSearchFields')]
    public function test_users_searches_contact_fields_without_leaking_other_roles(string $field): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $match = User::factory()->create(['role' => 'customer', $field => 'needle@example.test']);
        $other = User::factory()->create(['role' => 'customer']);
        $internal = User::factory()->create(['role' => 'admin', $field => 'needle-other@example.test']);

        $table = Livewire::actingAs($admin)->test(UsersTable::class)
            ->set('search', 'needle');
        $table->assertViewHas('users', fn ($users): bool => $users->modelKeys() === [$match->id]);
        $table->assertDontSee($other->email)
            ->assertDontSee($internal->email === $match->email ? $internal->full_name : $internal->email)
            ->set('search', 'no-such-result')->assertSee('No se encontraron usuarios.')
            ->set('search', '   ')->assertViewHas('users', fn ($users): bool => $users->total() === 2);
    }

    public static function userSearchFields(): array
    {
        return array_map(fn (string $field): array => [$field], ['name', 'last_name', 'email', 'tax_id', 'phone', 'company', 'position']);
    }

    public function test_user_search_resets_pagination_and_matches_full_names(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $match = User::factory()->create(['role' => 'customer', 'name' => 'Ana', 'last_name' => 'Gomez']);
        User::factory()->count(100)->create(['role' => 'customer']);

        Livewire::actingAs($admin)->test(UsersTable::class)
            ->assertDontSee($match->email)
            ->call('setPage', 2)->assertSee($match->email)
            ->set('search', ' Ana Gomez ')
            ->assertSet('paginators.page', 1)
            ->assertSee($match->email)
            ->assertViewHas('users', fn ($users): bool => $users->total() === 1);
    }

    public function test_role_filters_are_preserved_for_admin_and_financial(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['role' => 'customer']);
        $financial = User::factory()->create(['role' => 'financial']);

        Livewire::actingAs($admin)->test(UsersTable::class, ['role' => 'admin'])
            ->set('search', $admin->email)->assertSee($admin->email)->assertDontSee($customer->email);

        Livewire::actingAs($financial)->test(UsersTable::class, ['role' => 'admin'])
            ->assertSee($customer->email)->assertDontSee($admin->email)
            ->set('search', $admin->email)->assertSee('No se encontraron usuarios.');
    }

    public function test_user_role_cannot_be_changed_by_the_client(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::actingAs(User::factory()->create(['role' => 'admin']))
            ->test(UsersTable::class)->set('role', 'superadmin');
    }

    public function test_campaign_search_matches_name_and_partner_and_can_be_cleared(): void
    {
        $partner = Partner::query()->where('slug', 'expansion')->firstOrFail();
        $campaign = $this->campaign($partner, 'Jornadas Finanzas');
        $other = $this->campaign($partner, 'Congreso Salud');

        Livewire::actingAs(User::factory()->create(['role' => 'admin']))->test(CampaignsTable::class)
            ->set('search', 'Finanzas')->assertSee($campaign->name)->assertDontSee($other->name)
            ->set('search', $partner->name)->assertSee($campaign->name)->assertSee($other->name)
            ->set('search', 'no-such-result')->assertSee('No se encontraron campañas.')
            ->set('search', '')->assertSee($campaign->name)->assertSee($other->name);
    }

    public function test_product_search_preserves_selected_partner_and_orders_newest_products_first(): void
    {
        $partner = Partner::query()->where('slug', 'expansion')->firstOrFail();
        $campaign = $this->campaign($partner, 'Campaña Actual');
        $later = $this->product($campaign, 'Evento Futuro', 'SKU-FUTURE', 10);
        $sooner = $this->product($campaign, 'Evento Proximo', 'SKU-SOON', 2);
        $past = $this->product($campaign, 'Evento Pasado', 'SKU-PAST', -2);
        $foreignPartner = $partner->replicate();
        $foreignPartner->slug = 'other';
        $foreignPartner->save();

        $foreign = $this->product($this->campaign($foreignPartner, 'Otra Cabecera'), 'Evento Ajeno', 'SKU-FOREIGN', 1);

        $table = Livewire::actingAs(User::factory()->create(['role' => 'admin']))->test(ProductsTable::class);
        $table->assertSeeInOrder([$past->name, $sooner->name, $later->name]);
        $table->assertDontSee($foreign->name)
            ->set('search', 'Evento')->assertDontSee($foreign->name)
            ->set('search', 'SKU-FUTURE')->assertSee($later->name)->assertDontSee($sooner->name)
            ->set('search', 'Pasado')->assertSee($past->name)->assertDontSee($later->name)
            ->set('search', 'SKU-FOREIGN')->assertSee('No se encontraron productos.')
            ->set('search', '')->assertSee($sooner->name)->assertSee($later->name);
    }

    public function test_product_catalogue_shows_configuration_and_rightmost_actions_without_registration_queries(): void
    {
        $partner = Partner::query()->where('slug', 'expansion')->firstOrFail();
        $campaign = $this->campaign($partner, 'Campaña del catálogo');
        $product = $this->product($campaign, 'Producto del catálogo', 'SKU-CATALOG', 2);
        $product->update(['price' => 125.50]);

        $admin = User::factory()->create(['role' => 'admin']);
        $connection = DB::connection('tenant');
        $connection->enableQueryLog();
        $connection->flushQueryLog();

        try {
            $table = Livewire::actingAs($admin)->test(ProductsTable::class);
            $table->assertSeeInOrder(['Producto', 'Campaña', 'Fecha de inicio', 'Precio', 'Acciones'])
                ->assertSee('SKU-CATALOG')->assertSee($campaign->name)->assertSee('125,50 €')
                ->assertSee('Inscripciones API activas')->assertDontSee('Sin valorar')->assertDontSee('Aceptadas')
                ->assertDontSee('Pagadas')->assertDontSee('Sin pagar')->assertDontSee('presencial')
                ->assertViewHas('products', fn ($products): bool => $products->every(fn (Product $product): bool => $product->relationLoaded('campaign')));
            $queries = $connection->getQueryLog();
        } finally {
            $connection->disableQueryLog();
        }

        foreach ($queries as $query) {
            $this->assertStringNotContainsString('registrations', strtolower($query['query']));
        }
        $this->assertRightmostRowActions($table->html(), [
            route('products.edit', ['product' => $product, 'search' => '', 'catalog_partner' => (string) $partner->id, 'catalog_campaign' => '', 'catalog_page' => 1]),
            route('products.create', ['duplicate' => $product->id]),
        ]);
        $table->set('search', 'missing')->assertSee('No se encontraron productos.')
            ->assertSee('Limpiar filtros')->assertSee('0 productos')
            ->call('clearFilters')->assertSee($product->name)->assertSee('1 producto')
            ->assertDontSee('Limpiar filtros');
    }

    public function test_campaign_catalogue_groups_identity_and_rightmost_actions_with_clear_empty_states(): void
    {
        $partner = Partner::query()->where('slug', 'expansion')->firstOrFail();
        $campaign = $this->campaign($partner, 'Campaña del catálogo');
        $table = Livewire::actingAs(User::factory()->create(['role' => 'admin']))->test(CampaignsTable::class);
        $table->assertSeeInOrder(['Campaña', 'Cabecera', 'Acciones'])
            ->assertSee($campaign->name)->assertSee('TEST')->assertSee('Sin imagen')->assertSee('1 campaña');

        $this->assertRightmostRowActions($table->html(), [
            route('campaigns.edit', $campaign),
            route('campaigns.create', ['duplicate' => $campaign->id]),
        ]);
        $table->set('search', 'missing')->assertSee('No se encontraron campañas.')
            ->assertSee('Limpiar filtros')->assertSee('0 campañas')
            ->call('clearFilters')->assertSee($campaign->name)->assertDontSee('Limpiar filtros');
    }

    public function test_products_are_paginated_in_twenty_newest_first_and_filters_reset_the_page(): void
    {
        $partner = Partner::query()->where('slug', 'expansion')->sole();
        $campaign = $this->campaign($partner, 'Campaña principal');
        $ids = [];
        for ($index = 1; $index <= 25; $index++) {
            $product = $this->product($campaign, 'Producto '.$index, 'SKU-'.$index, $index);
            $product->forceFill(['created_at' => now()->subDays(30 - $index)])->save();
            $ids[] = $product->id;
        }
        $otherCampaign = $this->campaign($partner, 'Campaña secundaria');
        $other = $this->product($otherCampaign, 'Producto secundario', 'SECONDARY', 1);
        $expected = array_merge([$other->id], array_reverse($ids));

        $table = Livewire::actingAs(User::factory()->create(['role' => 'admin']))->test(ProductsTable::class);
        $table->assertViewHas('products', fn ($products): bool => $products->perPage() === 20
                && $products->total() === 26 && $products->modelKeys() === array_slice($expected, 0, 20));
        $table->call('setPage', 2)
            ->assertViewHas('products', fn ($products): bool => $products->modelKeys() === array_slice($expected, 20));
        $table->set('campaign', (string) $campaign->id)->assertSet('paginators.page', 1)
            ->assertViewHas('products', fn ($products): bool => $products->total() === 25);
        $table->call('setPage', 2)->set('search', 'SKU-1')->assertSet('paginators.page', 1)
            ->assertViewHas('products', fn ($products): bool => $products->total() === 11);
        $table->call('setPage', 2)->set('partner', '')->assertSet('paginators.page', 1)->assertSet('campaign', '')
            ->call('clearFilters')->assertSet('search', '')->assertSet('partner', '')
            ->assertViewHas('products', fn ($products): bool => $products->total() === 26);
    }

    public function test_product_campaign_options_follow_partner_and_incompatible_filters_return_no_results(): void
    {
        $partner = Partner::query()->where('slug', 'expansion')->sole();
        $other = $partner->replicate();
        $other->slug = 'another';
        $other->save();

        $localCampaign = $this->campaign($partner, 'Local');
        $otherCampaign = $this->campaign($other, 'Other');
        $local = $this->product($localCampaign, 'Producto local', 'LOCAL', 1);
        $foreign = $this->product($otherCampaign, 'Producto otra cabecera', 'OTHER', 2);
        $unassigned = $this->product($localCampaign, 'Sin campaña asignada', 'ORPHAN', 3);
        $unassigned->update(['campaign_id' => null]);

        $table = Livewire::actingAs(User::factory()->create(['role' => 'admin']))->test(ProductsTable::class);
        $table->set('campaign', (string) $localCampaign->id)
            ->set('partner', (string) $other->id)->assertSet('campaign', '')
            ->assertViewHas('campaigns', fn ($campaigns): bool => $campaigns->modelKeys() === [$otherCampaign->id]);
        $table->assertSee($foreign->name)->assertDontSee($local->name)
            ->set('campaign', (string) $localCampaign->id)->assertSee('No se encontraron productos.')
            ->set('campaign', '999999')->assertSee('No se encontraron productos.')
            ->call('clearFilters')->assertDontSee($unassigned->name)
            ->assertViewHas('products', fn ($products): bool => $products->total() === 2)
            ->assertViewHas('campaigns', fn ($campaigns): bool => $campaigns->count() === 2);
    }

    public function test_campaigns_have_twenty_per_page_partner_filter_and_reset_pagination_on_search(): void
    {
        $partner = Partner::query()->where('slug', 'expansion')->sole();
        $ids = [];
        for ($index = 1; $index <= 25; $index++) {
            $ids[] = $this->campaign($partner, 'Campaña '.$index)->id;
        }
        $otherPartner = $partner->replicate();
        $otherPartner->slug = 'other';
        $otherPartner->save();

        $other = $this->campaign($otherPartner, 'Otra campaña');
        $expected = array_reverse($ids);

        $table = Livewire::actingAs(User::factory()->create(['role' => 'admin']))->test(CampaignsTable::class);
        $table->assertViewHas('campaigns', fn ($campaigns): bool => $campaigns->perPage() === 20
            && $campaigns->total() === 25 && $campaigns->modelKeys() === array_slice($expected, 0, 20));
        $table->assertDontSee($other->name)
            ->call('setPage', 2)
            ->assertViewHas('campaigns', fn ($campaigns): bool => $campaigns->modelKeys() === array_slice($expected, 20));
        $table->set('search', 'Campaña 1')->assertSet('paginators.page', 1)
            ->assertViewHas('campaigns', fn ($campaigns): bool => $campaigns->total() === 11);
        $table->set('search', '')->call('setPage', 2)->set('partner', (string) $otherPartner->id)
            ->assertSet('paginators.page', 1)->assertSee($other->name)
            ->assertViewHas('campaigns', fn ($campaigns): bool => $campaigns->total() === 1);
        $table->set('partner', '999999')->assertSee('No se encontraron campañas.')
            ->call('clearFilters')->assertSet('partner', '')
            ->assertViewHas('campaigns', fn ($campaigns): bool => $campaigns->total() === 26);
    }

    public function test_catalogue_partner_filters_can_be_restored_from_url_including_all_partners(): void
    {
        $partner = Partner::query()->where('slug', 'expansion')->sole();
        $other = $partner->replicate();
        $other->slug = 'other';
        $other->save();

        $campaign = $this->campaign($other, 'Otra campaña');
        $product = $this->product($campaign, 'Producto otra cabecera', 'OTHER', 1);
        $user = User::factory()->create(['role' => 'admin']);

        Livewire::actingAs($user)->withQueryParams(['partner' => (string) $other->id, 'campaign' => (string) $campaign->id])
            ->test(ProductsTable::class)->assertSet('partner', (string) $other->id)->assertSet('campaign', (string) $campaign->id)
            ->assertSee($product->name);
        Livewire::actingAs($user)->withQueryParams(['partner' => ''])
            ->test(ProductsTable::class)->assertSet('partner', '')->assertSee($product->name);
        Livewire::actingAs($user)->withQueryParams(['partner' => (string) $other->id])
            ->test(CampaignsTable::class)->assertSet('partner', (string) $other->id)->assertSee($campaign->name);
        Livewire::actingAs($user)->withQueryParams(['partner' => ''])
            ->test(CampaignsTable::class)->assertSet('partner', '')->assertSee($campaign->name);
        $this->actingAsWebUser($user)->get(route('products.index', ['partner' => '']))->assertOk()->assertSee($product->name);
        $this->get(route('campaigns.index', ['partner' => '']))->assertOk()->assertSee($campaign->name);
    }

    public function test_product_details_and_editing_preserve_catalogue_filters_and_page_on_return(): void
    {
        $partner = Partner::query()->where('slug', 'expansion')->sole();
        $campaign = $this->campaign($partner, 'Campaña');
        $product = $this->product($campaign, 'Producto', 'SKU', 1);
        $this->actingAsWebUser(User::factory()->create(['role' => 'admin']));
        foreach ([(string) $partner->id, 'all'] as $selectedPartner) {
            $context = ['search' => 'SKU', 'catalog_partner' => $selectedPartner, 'catalog_campaign' => (string) $campaign->id, 'catalog_page' => 2];
            $returnUrl = route('products.index', [
                'search' => 'SKU', 'partner' => $selectedPartner === 'all' ? '' : $selectedPartner,
                'campaign' => (string) $campaign->id, 'page' => 2,
            ]);
            $this->get(route('products.show', ['product' => $product] + $context))->assertOk()->assertSeeHtml('href="'.e($returnUrl).'"');
            $this->get(route('products.edit', ['product' => $product] + $context))->assertOk()->assertSeeHtml('href="'.e($returnUrl).'"');
        }
    }

    /** @param list<string> $expectedUrls */
    private function assertRightmostRowActions(string $html, array $expectedUrls): void
    {
        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($dom);
        $links = $xpath->query('//tbody/tr[1]/td[last()]//a');
        $this->assertCount(2, $links);
        foreach ($expectedUrls as $index => $url) {
            $link = $links->item($index);
            $this->assertInstanceOf(DOMElement::class, $link);
            $this->assertSame($url, $link->getAttribute('href'));
            $actions = $link->parentNode;
            $this->assertInstanceOf(DOMElement::class, $actions);
            $this->assertStringContainsString('justify-end', $actions->getAttribute('class'));
        }
    }

    public function test_product_partner_filter_can_select_other_partners_within_the_tenant(): void
    {
        $partner = Partner::query()->where('slug', 'expansion')->sole();
        $other = $partner->replicate();
        $other->slug = 'other';
        $other->name = 'Otra cabecera';
        $other->save();

        $local = $this->product($this->campaign($partner, 'Campaña local'), 'Producto local', 'LOCAL', 1);
        $foreign = $this->product($this->campaign($other, 'Campaña otra'), 'Producto otra cabecera', 'OTHER', 2);

        Livewire::actingAs(User::factory()->create(['role' => 'admin']))->test(ProductsTable::class)
            ->assertSee($local->name)->assertDontSee($foreign->name)
            ->set('partner', (string) $other->id)->assertSee($foreign->name)->assertDontSee($local->name)
            ->set('partner', '')->assertSee($foreign->name)->assertSee($local->name)
            ->set('partner', '999999')->assertSee('No se encontraron productos.');
    }

    #[DataProvider('tables')]
    public function test_tables_recheck_access_on_search(string $component): void
    {
        $actor = User::factory()->create(['role' => 'admin']);
        $table = Livewire::actingAs($actor)->test($component);
        $actor->update(['role' => 'staff']);
        $table->set('search', 'anything')->assertForbidden();
    }

    #[DataProvider('tables')]
    public function test_tables_reject_unauthenticated_access(string $component): void
    {
        Livewire::test($component)->assertForbidden();
    }

    public static function tables(): array
    {
        return [[UsersTable::class], [CampaignsTable::class], [ProductsTable::class]];
    }

    private function campaign(Partner $partner, string $name): Campaign
    {
        return Campaign::query()->forceCreate([
            'name' => $name,
            'folder' => fake()->uuid(),
            'partner_id' => $partner->id,
            'mailer' => 'smtp',
            'from_address' => 'noreply@example.test',
            'from_name' => $name,
            'url' => 'https://example.test',
            'short_name' => 'TEST',
            'conditions' => 'Conditions',
            'legal' => 'Legal',
        ]);
    }

    private function product(Campaign $campaign, string $name, string $code, int $days): Product
    {
        return Product::query()->create([
            'name' => $name,
            'product_id' => $code,
            'campaign_id' => $campaign->id,
            'description' => 'Description',
            'price' => 0,
            'mode' => 'presencial',
            'place' => 'Madrid',
            'start_date' => now()->addDays($days),
            'end_date' => now()->addDays($days + 1),
            'max_quantity' => 0,
        ]);
    }
}
