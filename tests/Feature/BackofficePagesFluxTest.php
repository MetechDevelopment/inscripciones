<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Checkout;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class BackofficePagesFluxTest extends TestCase
{
    use RefreshDatabase;

    public function test_backoffice_index_and_show_pages_render_flux_layouts(): void
    {
        [$admin, $partner, $campaign, $product, $user, $registration] = $this->createBackofficeScenario();

        $this
            ->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('users.index', ['role' => 'customer']))
            ->assertOk()->assertSee('Gestión de usuarios')->assertSeeHtml('data-flux-table');

        $this
            ->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('users.show', ['user' => $user]))
            ->assertOk()
            ->assertDontSee('Tokens API')
            ->assertSee($user->full_name);

        $this
            ->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('products.index'))
            ->assertOk()
            ->assertSee('Catálogo de productos')
            ->assertSee($product->name);

        $this
            ->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('products.show', ['product' => $product]))
            ->assertOk()
            ->assertSee('Ficha del producto')
            ->assertSee('Inscripciones');

        $this
            ->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('partners.index'))
            ->assertOk()
            ->assertSee('Cabeceras')
            ->assertSee($partner->name);

        $this
            ->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('partners.show', ['partner' => $partner]))
            ->assertOk()
            ->assertSee('Productos')
            ->assertSee($product->name);

        $this
            ->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('campaigns.index'))
            ->assertOk()
            ->assertSee('Campañas')
            ->assertSee($campaign->name);

        $this
            ->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('registrations.index'))
            ->assertOk()
            ->assertSee('Listado de inscripciones')
            ->assertSee($user->full_name);

        $this
            ->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('registrations.show', ['registration' => $registration]))
            ->assertOk()
            ->assertSee('Inscripción')
            ->assertSee('Sin valorar');

        $this
            ->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('invoices.index'))
            ->assertOk()
            ->assertSee('Facturación')
            ->assertSee('Enviadas a facturar');
    }

    public function test_superadmin_can_manage_staff_api_tokens_in_flux_profile(): void
    {
        $superadmin = User::factory()->create(['role' => 'superadmin']);
        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAsWebUser($superadmin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('users.show', ['user' => $staff]))
            ->assertOk()
            ->assertSee('Tokens API')
            ->assertSeeHtml('data-flux-heading')
            ->assertSee($staff->full_name);
    }

    /**
     * @return array{0: User, 1: Partner, 2: Campaign, 3: Product, 4: User, 5: Registration}
     */
    private function createBackofficeScenario(): array
    {
        $now = now();
        $partner = Partner::query()->where('slug', 'expansion')->firstOrFail();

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
            'product_id' => 'SKU-PAGES-001',
            'name' => 'Evento Pages',
            'description' => 'Desc',
            'price' => 100,
            'mode' => 'presencial',
            'place' => 'Madrid',
            'start_date' => now()->addDays(5),
            'end_date' => now()->addDays(6),
            'campaign_id' => $campaign->id,
            'first_action' => null,
            'max_quantity' => 0,
        ]);

        $admin = User::factory()->create([
            'role' => 'admin',
            'email' => 'admin.pages@example.com',
        ]);

        $user = User::factory()->create([
            'role' => 'customer',
            'email' => 'attendee.pages@example.com',
            'name' => 'Ana',
            'last_name' => 'Pérez',
        ]);

        $checkout = Checkout::query()->create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'amount' => 100,
            'quantity' => 1,
            'method' => 'card',
            'token' => 'checkout-pages-token',
            'status' => 'new',
            'tpv' => null,
        ]);

        $registration = Registration::query()->create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'checkout_id' => $checkout->id,
            'status' => 'new',
            'type' => 'asistente',
            'metadata' => [],
            'promo' => null,
            'asigned' => false,
        ]);

        return [$admin, $partner, $campaign, $product, $user, $registration];
    }
}
