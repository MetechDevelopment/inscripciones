<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Partner;
use App\Models\Product;
use App\Models\User;
use App\Services\InternalOtp;
use App\Services\PartnerAccess;
use App\Services\WebSession;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Multitenancy\Models\Tenant;
use Tests\TestCase;

class PartnerSelectionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Tenant::current()->domain = 'unidadeditorial.es';
        $original = Partner::query()->where('slug', 'expansion')->sole();

        foreach (['marca', 'telva', 'unidadeditorial', 'diariomedico', 'elmundo'] as $slug) {
            $partner = $original->replicate();
            $partner->slug = $slug;
            $partner->name = $slug;
            $partner->save();
        }
    }

    #[DataProvider('roles')]
    public function test_all_internal_roles_can_switch_from_the_responsive_sidebar(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $this->actingAsWebUser($user)->get('/account/password')->assertOk()
            ->assertSeeText('Cambiar cabecera')
            ->assertSeeText('Expansión · Actual')
            ->assertSeeText('Unidad Editorial')
            ->assertSeeHtml('aria-label="Cambiar cabecera. Actual: Expansión"')
            ->assertSeeHtml('action="'.route('partners.switch').'"')
            ->assertSeeHtml('name="destination" value="marca"')
            ->assertSeeHtml('name="destination" value="unidadeditorial"')
            ->assertDontSeeHtml('name="destination" value="expansion"');
    }

    public function test_other_tenants_do_not_see_the_selector_even_with_internal_roles(): void
    {
        Tenant::current()->domain = 'another.example';
        $this->actingAsWebUser(User::factory()->create(['role' => 'superadmin']))
            ->get('/account/password')->assertOk()
            ->assertDontSeeText('Cambiar cabecera');
    }

    public function test_missing_destinations_are_not_offered_or_accepted(): void
    {
        Partner::query()->where('slug', 'marca')->delete();
        $user = User::factory()->create(['role' => 'admin']);
        $this->actingAsWebUser($user)->get('/account/password')->assertOk()
            ->assertDontSeeHtml('name="destination" value="marca"');
        $this->post('/partners/switch', ['destination' => 'marca'])->assertSessionHasErrors('destination');
    }

    public function test_guest_login_has_no_switcher(): void
    {
        $this->get('/login')->assertOk()->assertDontSeeText('Cambiar cabecera');
    }

    #[DataProvider('roles')]
    public function test_switch_is_a_local_session_change_without_another_login(string $role): void
    {
        Notification::fake();
        $user = User::factory()->create(['role' => $role]);
        $this->actingAsWebUser($user)->get('/account/password')->assertOk();
        $sessionId = session()->getId();
        $marker = session(WebSession::MARKER);
        $version = $user->auth_version;

        $response = $this->withCookie(session()->getName(), $sessionId)
            ->post('/partners/switch', ['destination' => 'marca'])
            ->assertRedirect('/dashboard')
            ->assertSessionHas(PartnerAccess::SESSION_KEY, 'marca')
            ->assertSessionHas(WebSession::MARKER, $marker)
            ->assertSessionMissing(InternalOtp::CHALLENGE);

        $this->assertSame($sessionId, $response->getCookie(session()->getName())->getValue());
        $this->assertAuthenticatedAs($user);
        $this->assertSame($role, Auth::user()->role);
        $this->assertSame($version, $user->fresh()->auth_version);
        $this->assertSame(0, $user->tokens()->count());
        Notification::assertNothingSent();

        $this->get('/dashboard')->assertOk()
            ->assertSeeText('Marca · Actual')
            ->assertSeeHtml('class="marca h-full antialiased"');
        $this->get('/account/password')->assertOk()->assertSeeText('Marca · Actual');
        $this->assertSame('marca', Partner::query()->current()->sole()->slug);
    }

    public function test_domain_is_only_the_initial_choice_and_selection_survives_navigation(): void
    {
        $this->actingAsWebUser(User::factory()->create(['role' => 'admin']))
            ->get('https://inscripciones.marca.com.test/account/password')->assertOk()
            ->assertSeeText('Marca · Actual');
        $this->post('https://inscripciones.marca.com.test/partners/switch', ['destination' => 'telva'])
            ->assertRedirect('https://inscripciones.marca.com.test/dashboard');
        $this->get('https://inscripciones.marca.com.test/dashboard')->assertOk()
            ->assertSeeText('Telva · Actual');
    }

    public function test_dashboard_and_products_use_the_selected_partner_not_the_host(): void
    {
        $this->campaign(Partner::query()->where('slug', 'expansion')->sole(), 'Expansion');
        $this->campaign(Partner::query()->where('slug', 'marca')->sole(), 'Marca');
        $this->actingAsWebUser(User::factory()->create(['role' => 'admin']))
            ->post('/partners/switch', ['destination' => 'marca'])->assertRedirect('/dashboard');

        $this->get('/dashboard')->assertOk()
            ->assertSeeText('Campaña Marca contexto')
            ->assertDontSeeText('Campaña Expansion contexto');
        $this->get('/products')->assertOk()
            ->assertSeeText('Producto Marca contexto')
            ->assertDontSeeText('Producto Expansion contexto');
    }

    public function test_livewire_updates_keep_the_selected_context_after_the_initial_render(): void
    {
        $this->campaign(Partner::query()->where('slug', 'expansion')->sole(), 'Expansion');
        $this->campaign(Partner::query()->where('slug', 'marca')->sole(), 'Marca');
        $page = $this->actingAsWebUser(User::factory()->create(['role' => 'admin']))
            ->withSession([PartnerAccess::SESSION_KEY => 'marca'])->get('/products')->assertOk();
        preg_match('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches);
        Livewire::flushState();
        Auth::forgetGuards();
        $response = $this->withCookie(session()->getName(), $page->getCookie(session()->getName())->getValue())
            ->postJson(Livewire::getUpdateUri(), [
                'components' => [['snapshot' => html_entity_decode($matches[1], ENT_QUOTES), 'updates' => ['search' => 'Marca'], 'calls' => []]],
            ], ['X-Livewire' => 'true'])->assertOk();
        $this->assertStringContainsString('Producto Marca contexto', $response->json('components.0.effects.html'));
        $this->assertStringNotContainsString('Producto Expansion contexto', $response->json('components.0.effects.html'));
        $this->assertSame('marca', request()->attributes->get('current_partner')->slug);
    }

    public function test_an_already_open_component_does_not_silently_switch_its_partner(): void
    {
        $this->campaign(Partner::query()->where('slug', 'marca')->sole(), 'Marca');
        $this->campaign(Partner::query()->where('slug', 'telva')->sole(), 'Telva');
        $page = $this->actingAsWebUser(User::factory()->create(['role' => 'admin']))
            ->withSession([PartnerAccess::SESSION_KEY => 'marca'])->get('/products')->assertOk();
        preg_match('/wire:snapshot="([^"]+)"/', $page->getContent(), $matches);
        $this->withCookie(session()->getName(), $page->getCookie(session()->getName())->getValue())
            ->post('/partners/switch', ['destination' => 'telva'])->assertRedirect('/dashboard');
        $this->get('/products')->assertOk()->assertSeeText('Producto Telva contexto')->assertDontSeeText('Producto Marca contexto');
        Livewire::flushState();
        Auth::forgetGuards();
        $response = $this->postJson(Livewire::getUpdateUri(), [
            'components' => [['snapshot' => html_entity_decode($matches[1], ENT_QUOTES), 'updates' => ['search' => 'Marca'], 'calls' => []]],
        ], ['X-Livewire' => 'true'])->assertOk();
        $this->assertStringContainsString('Producto Marca contexto', $response->json('components.0.effects.html'));
        $this->assertStringNotContainsString('Producto Telva contexto', $response->json('components.0.effects.html'));
        $this->assertSame('telva', request()->attributes->get('current_partner')->slug);
    }

    public function test_public_pages_keep_the_host_header_even_with_an_internal_selection(): void
    {
        $campaign = $this->campaign(Partner::query()->where('slug', 'expansion')->sole(), 'Expansion');
        $this->actingAsWebUser(User::factory()->create(['role' => 'admin']))
            ->withSession([PartnerAccess::SESSION_KEY => 'marca']);
        $this->get('/terminos-y-condiciones?c='.$campaign->public_id)->assertOk()
            ->assertSeeHtml('class="expansion domain-expansion"')
            ->assertSessionHas(PartnerAccess::SESSION_KEY, 'marca');
    }

    public function test_other_tenants_cannot_write_or_apply_the_ue_selection(): void
    {
        Tenant::current()->domain = 'another.example';
        $this->actingAsWebUser(User::factory()->create(['role' => 'superadmin']))
            ->withSession([PartnerAccess::SESSION_KEY => 'marca'])
            ->get('/account/password')->assertOk()
            ->assertSeeHtml('class="expansion h-full antialiased"')
            ->assertSessionMissing(PartnerAccess::SESSION_KEY);
        $this->post('/partners/switch', ['destination' => 'marca'])->assertForbidden();
    }

    public function test_deleted_selection_falls_back_to_the_host_without_removing_authentication(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->actingAsWebUser($user)->withSession([PartnerAccess::SESSION_KEY => 'marca']);
        Partner::query()->where('slug', 'marca')->delete();
        $this->get('/dashboard')->assertOk()->assertSeeText('Expansión · Actual')
            ->assertSessionMissing(PartnerAccess::SESSION_KEY);
        $this->assertAuthenticatedAs($user);
    }

    public function test_invalid_selection_never_replaces_the_existing_choice(): void
    {
        $this->actingAsWebUser(User::factory()->create(['role' => 'admin']))
            ->withSession([PartnerAccess::SESSION_KEY => 'marca']);
        $this->post('/partners/switch', ['destination' => 'https://untrusted.example'])
            ->assertSessionHasErrors('destination')
            ->assertSessionHas(PartnerAccess::SESSION_KEY, 'marca');
    }

    public function test_guests_and_password_only_sessions_cannot_switch(): void
    {
        $this->post('/partners/switch', ['destination' => 'marca'])->assertRedirect('/login');
        $this->withSession([InternalOtp::CHALLENGE => 'pending'])
            ->post('/partners/switch', ['destination' => 'marca'])->assertRedirect('/login')
            ->assertSessionMissing(PartnerAccess::SESSION_KEY);
    }

    public function test_switch_requires_csrf(): void
    {
        $this->actingAsWebUser(User::factory()->create(['role' => 'admin']));
        $this->app->instance('env', 'production');
        $this->post('/partners/switch', ['destination' => 'marca'])->assertStatus(419)
            ->assertSessionMissing(PartnerAccess::SESSION_KEY);
    }

    private function campaign(Partner $partner, string $label): Campaign
    {
        $campaign = new Campaign;
        $campaign->forceFill([
            'name' => 'Campaña '.$label.' contexto',
            'folder' => $label,
            'partner_id' => $partner->id,
            'url' => 'https://public.example.test',
            'short_name' => $label,
            'conditions' => 'Conditions',
            'legal' => 'Legal',
            'mailer' => 'array',
            'from_address' => 'test@example.test',
            'from_name' => $label,
        ])->save();
        $product = new Product;
        $product->forceFill([
            'name' => 'Producto '.$label.' contexto',
            'product_id' => $label,
            'campaign_id' => $campaign->id,
            'start_date' => now(),
            'end_date' => now()->addDay(),
            'status' => 'active',
        ])->save();

        return $campaign;
    }

    public static function roles(): array
    {
        return [['admin'], ['financial'], ['superadmin']];
    }
}
