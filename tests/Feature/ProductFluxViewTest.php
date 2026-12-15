<?php

namespace Tests\Feature;

use App\Livewire\Registration\Table as RegistrationTable;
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
use Livewire\Livewire;
use Tests\TestCase;

class ProductFluxViewTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_show_uses_flux_sections(): void
    {
        [$admin, $product, $registration] = $this->createScenario();

        $response = $this
            ->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('products.show', ['product' => $product]));

        $response->assertOk();
        $response->assertSeeInOrder(['Inscripciones', 'Detalles', 'Buscar asistentes', 'Ficha del producto']);
        $this->get(route('products.show', ['product' => $product, 'from' => 'inicio', 'search' => 'evento', 'list_page' => 3]))
            ->assertSee(route('dashboard', ['search' => 'evento', 'page' => 3]));
        $response->assertSee('Ficha del producto');
        $response->assertSee('Resumen de inscripciones');
        $response->assertSee('Inscripciones');
        $response->assertSee($registration->user->full_name);
    }

    public function test_product_details_group_event_information_and_registration_figures(): void
    {
        [$admin, $product] = $this->createScenario();
        $product->update(['start_date' => '2026-07-14 09:30:00', 'end_date' => '2026-07-15 18:00:00']);

        $response = $this->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('products.show', ['product' => $product]));

        $response->assertOk()
            ->assertSeeInOrder(['Ficha del producto', 'Cabecera', 'Campaña', 'Descripción', 'Cuándo y dónde', 'Inicio', 'Fin', 'Ubicación', 'Resumen de inscripciones'])
            ->assertSee('120,00 EUR')
            ->assertSee('Madrid')
            ->assertSee('14 jul. 2026')
            ->assertSee('09:30 h');

        $response->assertSeeHtml('alt="Campaign"')
            ->assertSeeHtml(asset('storage/campaigns/banner.png'))
            ->assertSeeTextInOrder([
                'Resumen de inscripciones',
                'Completadas', '1',
                'Pendientes', '0',
                'Asistentes previstos', '2',
            ]);
    }

    public function test_product_details_handle_free_online_events_and_missing_optional_content(): void
    {
        [$admin, $product] = $this->createScenario();
        $product->update(['price' => 0, 'mode' => 'online', 'place' => null, 'description' => null]);
        $product->campaign->update(['image' => null]);

        $response = $this->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('products.show', ['product' => $product]));

        $response->assertOk()
            ->assertSee('Acceso gratuito')
            ->assertSee('Evento online')
            ->assertDontSee('Ubicación')
            ->assertDontSee('Lugar pendiente de definir')
            ->assertDontSee('Descripción');

        $product->update(['mode' => 'presencial']);
        $this->get(route('products.show', ['product' => $product]))
            ->assertOk()->assertSee('Lugar pendiente de definir');
    }

    public function test_registration_toolbar_and_pagination_stay_outside_the_scrollable_rows(): void
    {
        [$admin, $product, $registration] = $this->createScenario();

        $table = Livewire::actingAs($admin)
            ->test(RegistrationTable::class, ['product' => $product]);

        $table->set('selectedRegistrations', [$registration->id])
            ->assertViewHas('mixedSelection', false)
            ->assertSeeHtml('data-registration-table')
            ->assertSeeHtml('overscroll-contain')
            ->assertSeeHtml('data-flux-pagination')
            ->assertSeeHtmlInOrder([
                'wire:loading.remove',
                'wire:click="verifyRegistrations"',
                'wire:loading.flex',
                'Actualizando selección…',
                'Más acciones',
                '<thead',
                'sticky top-0',
                'Asistente',
            ]);

        $other = $registration->replicate()->fill(['status' => 'new']);
        $other->save();

        $table->set('selectedRegistrations', [$registration->id, $other->id])
            ->assertViewHas('mixedSelection', true)
            ->assertSeeHtmlInOrder([
                'wire:loading.remove',
                'w-64',
                'Selecciona un único estado.',
                'wire:loading.flex',
                'Actualizando selección…',
                'Más acciones',
            ])
            ->assertDontSeeHtml('wire:click="acceptRegistrations"')
            ->assertDontSeeHtml('wire:click="denyRegistrations"')
            ->assertDontSeeHtml('wire:click="verifyRegistrations"');
    }

    public function test_registration_details_group_information_and_require_email_confirmation(): void
    {
        [$admin, $product, $registration] = $this->createScenario();

        $response = $this->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('products.show', ['product' => $product]));

        $response->assertOk()
            ->assertSeeInOrder(['Datos de contacto', 'Datos de la inscripción', 'Gestión de la inscripción', 'Reasignar entrada'])
            ->assertSee('Precio por entrada')
            ->assertSee('Acompañantes')
            ->assertSee('PROMO')
            ->assertSee('¿Reenviar correo?')
            ->assertSee('Confirmar reenvío');

        $response->assertSeeHtml('w-full max-w-3xl whitespace-normal text-left')
            ->assertSeeHtmlInOrder([
                'data-modal="registration-actions-'.$registration->id.'"',
                'Datos de contacto',
                'Datos de la inscripción',
                'Gestión de la inscripción',
                'data-modal="registration-resend-'.$registration->id.'"',
                '¿Reenviar correo?',
                route('registrations.resend-email', $registration),
                'Confirmar reenvío',
            ]);

        $registration->update(['status' => 'new', 'metadata' => []]);
        $registration->user->update(['company' => null, 'position' => null, 'phone' => null]);

        $this->get(route('products.show', ['product' => $product]))
            ->assertOk()
            ->assertSee('No indicado')
            ->assertDontSee('Reasignar entrada')
            ->assertDontSee('Acompañantes');
    }

    public function test_free_completed_registrations_show_an_unlabelled_date(): void
    {
        [$admin, $product, $registration] = $this->createScenario();
        $product->update(['price' => 0]);
        $registration->checkout->update(['amount' => 0, 'paid_at' => $registration->created_at]);

        $response = $this->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('products.show', ['product' => $product]));

        $response->assertOk()
            ->assertSee('Completada')
            ->assertSee($registration->created_at->translatedFormat('d M Y H:i'))
            ->assertDontSee('Pago ·')
            ->assertDontSee('Alta ·')
            ->assertDontSee('Fecha de pago')
            ->assertDontSee('Precio por entrada');
    }

    public function test_paid_registrations_keep_the_payment_date_label(): void
    {
        [$admin, $product, $registration] = $this->createScenario();
        $registration->checkout->update(['paid_at' => now()]);

        $this->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('products.show', ['product' => $product]))
            ->assertOk()
            ->assertSee('Completada')
            ->assertSee('Pago ·')
            ->assertSee('Fecha de pago');
    }

    public function test_registrations_index_renders_flux_table_component(): void
    {
        [$admin, , $registration] = $this->createScenario();

        $response = $this
            ->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('registrations.index'));

        $response->assertOk();
        $response->assertSee('Listado de inscripciones');
        $response->assertSee('Evento Flux');
        $response->assertSee($registration->user->full_name);
    }

    /**
     * @return array{0: User, 1: Product, 2: Registration}
     */
    private function createScenario(): array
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
            'image' => 'campaigns/banner.png',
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
            'product_id' => 'SKU-FLUX-001',
            'name' => 'Evento Flux',
            'description' => 'Descripcion de prueba',
            'price' => 120,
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
            'email' => 'admin@example.com',
        ]);

        $attendee = User::factory()->create([
            'role' => 'customer',
            'email' => 'attendee@example.com',
            'name' => 'Ana',
            'last_name' => 'Pérez',
            'company' => 'UE',
            'position' => 'Directora',
            'phone' => '600123123',
        ]);

        $checkout = Checkout::query()->create([
            'product_id' => $product->id,
            'user_id' => $attendee->id,
            'amount' => 120,
            'quantity' => 1,
            'method' => 'card',
            'token' => 'flux-view-token',
            'status' => 'paid',
            'tpv' => null,
        ]);

        $registration = Registration::query()->create([
            'user_id' => $attendee->id,
            'product_id' => $product->id,
            'checkout_id' => $checkout->id,
            'status' => 'paid',
            'type' => 'vip',
            'metadata' => ['entourage' => ['uno']],
            'promo' => 'PROMO',
            'asigned' => false,
        ]);

        return [$admin, $product, $registration];
    }
}
