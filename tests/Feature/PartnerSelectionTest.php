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
use PHPUnit\Framework\Assert;
use Spatie\Multitenancy\Models\Tenant;
use Tests\TestCase;

abstract class PartnerSelectionTest extends TestCase
{
    protected function campaign(Partner $partner, string $label): Campaign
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
}

pest()->extend(PartnerSelectionTest::class);

beforeEach(function (): void {

    Tenant::current()->domain = 'unidadeditorial.es';
    $original = Partner::query()->where('slug', 'expansion')->sole();

    foreach (['marca', 'telva', 'unidadeditorial', 'diariomedico', 'elmundo'] as $slug) {
        $partner = $original->replicate();
        $partner->slug = $slug;
        $partner->name = $slug;
        $partner->save();
    }
});

test('all internal roles can switch from the responsive sidebar', function (string $role): void {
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
})->with('roles');

test('other tenants do not see the selector even with internal roles', function (): void {
    Tenant::current()->domain = 'another.example';
    $this->actingAsWebUser(User::factory()->create(['role' => 'superadmin']))
        ->get('/account/password')->assertOk()
        ->assertDontSeeText('Cambiar cabecera');
});

test('missing destinations are not offered or accepted', function (): void {
    Partner::query()->where('slug', 'marca')->delete();
    $user = User::factory()->create(['role' => 'admin']);
    $this->actingAsWebUser($user)->get('/account/password')->assertOk()
        ->assertDontSeeHtml('name="destination" value="marca"');
    $this->post('/partners/switch', ['destination' => 'marca'])->assertSessionHasErrors('destination');
});

test('guest login has no switcher', function (): void {
    $this->get('/login')->assertOk()->assertDontSeeText('Cambiar cabecera');
});

test('switch is a local session change without another login', function (string $role): void {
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

    expect($response->getCookie(session()->getName())->getValue())->toBe($sessionId);
    $this->assertAuthenticatedAs($user);
    expect(Auth::user()->role)->toBe($role)
        ->and($user->fresh()->auth_version)->toBe($version)
        ->and($user->tokens()->count())->toBe(0);
    Notification::assertNothingSent();

    $this->get('/dashboard')->assertOk()
        ->assertSeeText('Marca · Actual')
        ->assertSeeHtml('class="marca h-full antialiased"');
    $this->get('/account/password')->assertOk()->assertSeeText('Marca · Actual');
    expect(Partner::query()->current()->sole()->slug)->toBe('marca');
})->with('roles');

test('domain is only the initial choice and selection survives navigation', function (): void {
    $this->actingAsWebUser(User::factory()->create(['role' => 'admin']))
        ->get('https://inscripciones.marca.com.test/account/password')->assertOk()
        ->assertSeeText('Marca · Actual');
    $this->post('https://inscripciones.marca.com.test/partners/switch', ['destination' => 'telva'])
        ->assertRedirect('https://inscripciones.marca.com.test/dashboard');
    $this->get('https://inscripciones.marca.com.test/dashboard')->assertOk()
        ->assertSeeText('Telva · Actual');
});

test('dashboard and products use the selected partner not the host', function (): void {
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
});

test('livewire updates keep the selected context after the initial render', function (): void {
    $this->campaign(Partner::query()->where('slug', 'expansion')->sole(), 'Expansion');
    $this->campaign(Partner::query()->where('slug', 'marca')->sole(), 'Marca');
    $page = $this->actingAsWebUser(User::factory()->create(['role' => 'admin']))
        ->withSession([PartnerAccess::SESSION_KEY => 'marca'])->get('/products')->assertOk();
    $html = $page->getContent();
    Assert::assertIsString($html);
    preg_match('/wire:snapshot="([^"]+)"/', $html, $matches);
    $snapshot = $matches[1] ?? null;
    Assert::assertIsString($snapshot);
    Livewire::flushState();
    Auth::forgetGuards();
    $response = $this->withCookie(session()->getName(), $page->getCookie(session()->getName())->getValue())
        ->postJson(Livewire::getUpdateUri(), [
            'components' => [['snapshot' => html_entity_decode($snapshot, ENT_QUOTES), 'updates' => ['search' => 'Marca'], 'calls' => []]],
        ], ['X-Livewire' => 'true'])->assertOk();
    expect($response->json('components.0.effects.html'))->toContain('Producto Marca contexto')
        ->and($response->json('components.0.effects.html'))->not->toContain('Producto Expansion contexto')
        ->and(request()->attributes->get('current_partner')->slug)->toBe('marca');
});

test('an already open component does not silently switch its partner', function (): void {
    $this->campaign(Partner::query()->where('slug', 'marca')->sole(), 'Marca');
    $this->campaign(Partner::query()->where('slug', 'telva')->sole(), 'Telva');
    $page = $this->actingAsWebUser(User::factory()->create(['role' => 'admin']))
        ->withSession([PartnerAccess::SESSION_KEY => 'marca'])->get('/products')->assertOk();
    $html = $page->getContent();
    Assert::assertIsString($html);
    preg_match('/wire:snapshot="([^"]+)"/', $html, $matches);
    $snapshot = $matches[1] ?? null;
    Assert::assertIsString($snapshot);
    $this->withCookie(session()->getName(), $page->getCookie(session()->getName())->getValue())
        ->post('/partners/switch', ['destination' => 'telva'])->assertRedirect('/dashboard');
    $this->get('/products')->assertOk()->assertSeeText('Producto Telva contexto')->assertDontSeeText('Producto Marca contexto');
    Livewire::flushState();
    Auth::forgetGuards();
    $response = $this->postJson(Livewire::getUpdateUri(), [
        'components' => [['snapshot' => html_entity_decode($snapshot, ENT_QUOTES), 'updates' => ['search' => 'Marca'], 'calls' => []]],
    ], ['X-Livewire' => 'true'])->assertOk();
    expect($response->json('components.0.effects.html'))->toContain('Producto Marca contexto')
        ->and($response->json('components.0.effects.html'))->not->toContain('Producto Telva contexto')
        ->and(request()->attributes->get('current_partner')->slug)->toBe('telva');
});

test('public pages keep the host header even with an internal selection', function (): void {
    $campaign = $this->campaign(Partner::query()->where('slug', 'expansion')->sole(), 'Expansion');
    $this->actingAsWebUser(User::factory()->create(['role' => 'admin']))
        ->withSession([PartnerAccess::SESSION_KEY => 'marca']);
    $this->get('/terminos-y-condiciones?c='.$campaign->public_id)->assertOk()
        ->assertSeeHtml('class="expansion domain-expansion"')
        ->assertSessionHas(PartnerAccess::SESSION_KEY, 'marca');
});

test('other tenants cannot write or apply the ue selection', function (): void {
    Tenant::current()->domain = 'another.example';
    $this->actingAsWebUser(User::factory()->create(['role' => 'superadmin']))
        ->withSession([PartnerAccess::SESSION_KEY => 'marca'])
        ->get('/account/password')->assertOk()
        ->assertSeeHtml('class="expansion h-full antialiased"')
        ->assertSessionMissing(PartnerAccess::SESSION_KEY);
    $this->post('/partners/switch', ['destination' => 'marca'])->assertForbidden();
});

test('deleted selection falls back to the host without removing authentication', function (): void {
    $user = User::factory()->create(['role' => 'admin']);
    $this->actingAsWebUser($user)->withSession([PartnerAccess::SESSION_KEY => 'marca']);
    Partner::query()->where('slug', 'marca')->delete();
    $this->get('/dashboard')->assertOk()->assertSeeText('Expansión · Actual')
        ->assertSessionMissing(PartnerAccess::SESSION_KEY);
    $this->assertAuthenticatedAs($user);
});

test('invalid selection never replaces the existing choice', function (): void {
    $this->actingAsWebUser(User::factory()->create(['role' => 'admin']))
        ->withSession([PartnerAccess::SESSION_KEY => 'marca']);
    $this->post('/partners/switch', ['destination' => 'https://untrusted.example'])
        ->assertSessionHasErrors('destination')
        ->assertSessionHas(PartnerAccess::SESSION_KEY, 'marca');
});

test('guests and password only sessions cannot switch', function (): void {
    $this->post('/partners/switch', ['destination' => 'marca'])->assertRedirect('/login');
    $this->withSession([InternalOtp::CHALLENGE => 'pending'])
        ->post('/partners/switch', ['destination' => 'marca'])->assertRedirect('/login')
        ->assertSessionMissing(PartnerAccess::SESSION_KEY);
});

test('switch requires csrf', function (): void {
    $this->actingAsWebUser(User::factory()->create(['role' => 'admin']));
    $this->app->instance('env', 'production');
    $this->post('/partners/switch', ['destination' => 'marca'])->assertStatus(419)
        ->assertSessionMissing(PartnerAccess::SESSION_KEY);
});

dataset('roles', function (): array {
    return [['admin'], ['financial'], ['superadmin']];
});
