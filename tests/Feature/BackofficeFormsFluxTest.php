<?php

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

class BackofficeFormsFluxTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_backoffice_forms_render_with_flux_fields(): void
    {
        [$admin, $partner, $campaign, $product, $user, $registration] = $this->createBackofficeScenario();

        $this
            ->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('users.create'))
            ->assertOk()->assertSee('Nuevo Usuario')->assertSeeHtml('data-flux-field');

        $this
            ->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('users.edit', ['user' => $user]))
            ->assertOk()->assertSee('Editar Usuario')->assertSeeHtml('data-flux-field');

        $this
            ->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('products.create'))
            ->assertOk()->assertSee('Nuevo Producto')->assertSeeHtml('data-flux-field');

        $this
            ->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('products.edit', ['product' => $product]))
            ->assertOk()->assertSee('Editar Producto')->assertSeeHtml('data-flux-field');

        $this
            ->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('partners.create'))
            ->assertOk()->assertSee('Nueva Cabecera')->assertSeeHtml('data-flux-field');

        $this
            ->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('partners.edit', ['partner' => $partner]))
            ->assertOk()->assertSee('Editar Cabecera')->assertSeeHtml('data-flux-field');

        $this
            ->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('campaigns.create'))
            ->assertOk()->assertSee('Nueva Campaña')->assertSeeHtml('data-flux-field');

        $this
            ->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('campaigns.edit', ['campaign' => $campaign]))
            ->assertOk()->assertSee('Editar Campaña')->assertSeeHtml('data-flux-field');

        $this
            ->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('registrations.create'))
            ->assertOk()->assertSee('Nueva Inscripción')->assertSeeHtml('data-flux-field');

        $this
            ->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('registrations.edit', ['registration' => $registration]))
            ->assertOk()->assertSee('Editar Inscripción')->assertSeeHtml('data-flux-field');
    }

    /**
     * @return array{0: User, 1: Partner, 2: Campaign, 3: Product, 4: User, 5: Registration}
     */
    private function createBackofficeScenario(): array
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
            'product_id' => 'SKU-FORMS-001',
            'name' => 'Evento Forms',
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
            'email' => 'admin.forms@example.com',
        ]);

        $user = User::factory()->create([
            'role' => 'customer',
            'email' => 'attendee.forms@example.com',
        ]);

        $checkout = Checkout::query()->create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'amount' => 100,
            'quantity' => 1,
            'method' => 'card',
            'token' => 'checkout-forms-token',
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
