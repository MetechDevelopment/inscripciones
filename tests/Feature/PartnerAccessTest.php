<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Partner;
use App\Models\User;
use App\Services\PartnerAccess;
use App\Services\WebSession;
use Illuminate\Http\Request;
use Illuminate\Session\SessionManager;
use Spatie\Multitenancy\Models\Tenant;
use Tests\TestCase;

abstract class PartnerAccessTest extends TestCase
{
    protected function authenticatedRequest(string $role): Request
    {
        $user = User::factory()->create(['role' => $role]);
        $this->actingAsWebUser($user);
        $request = Request::create('https://backoffice.example.test');
        $request->setLaravelSession(resolve(SessionManager::class)->driver());
        $request->setUserResolver(fn () => $user);

        return $request;
    }
}

pest()->extend(PartnerAccessTest::class);

beforeEach(function (): void {

    Tenant::current()->domain = 'unidadeditorial.es';
    $original = Partner::query()->where('slug', 'expansion')->sole();
    foreach (['marca', 'telva', 'unidadeditorial', 'diariomedico', 'elmundo'] as $slug) {
        $partner = $original->replicate();
        $partner->slug = $slug;
        $partner->save();
    }
});

test('internal accounts have a partner catalogue without origin dependencies', function (string $role): void {
    $request = $this->authenticatedRequest($role);
    $entries = resolve(PartnerAccess::class)->entries($request);
    expect(array_keys($entries))->toBe(['expansion', 'telva', 'marca', 'unidadeditorial', 'diariomedico', 'elmundo'])
        ->and($entries['unidadeditorial']['name'])->toBe('Unidad Editorial')
        ->and($entries['marca']['partner_id'])->toBe(Partner::query()->where('slug', 'marca')->sole()->id)
        ->and($entries['marca'])->not->toHaveKey('origin');
})->with('allowedRoles');

test('other roles do not have a catalogue', function (string $role): void {
    expect(resolve(PartnerAccess::class)->entries($this->authenticatedRequest($role)))->toBeEmpty();
})->with('deniedRoles');

test('guests password only and revoked sessions cannot choose headers', function (): void {
    $request = Request::create('https://backoffice.example.test');
    $request->setLaravelSession(resolve(SessionManager::class)->driver());
    $request->setUserResolver(fn (): null => null);

    expect(resolve(PartnerAccess::class)->entries($request))->toBeEmpty();

    $request = $this->authenticatedRequest('admin');
    $request->session()->forget(WebSession::MARKER);
    expect(resolve(PartnerAccess::class)->entries($request))->toBeEmpty();

    $request = $this->authenticatedRequest('admin');
    $request->user('web')->increment('auth_version');
    expect(resolve(PartnerAccess::class)->entries($request))->toBeEmpty();
});

test('another tenant does not get ue headers even with the same ids', function (): void {
    $request = $this->authenticatedRequest('superadmin');
    Tenant::current()->domain = 'another.example';
    expect(resolve(PartnerAccess::class)->entries($request))->toBeEmpty();
});

test('missing and ambiguous partners are not offered', function (): void {
    Partner::query()->where('slug', 'marca')->delete();
    Partner::query()->where('slug', 'telva')->sole()->replicate()->save();
    $entries = resolve(PartnerAccess::class)->entries($this->authenticatedRequest('admin'));
    expect($entries)->not->toHaveKey('marca')->not->toHaveKey('telva')
        ->toHaveKey('expansion');
});

dataset('allowedRoles', function (): array {
    return [['admin'], ['financial'], ['superadmin']];
});

dataset('deniedRoles', function (): array {
    return [['customer'], ['staff']];
});
