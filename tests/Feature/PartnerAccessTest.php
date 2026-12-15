<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Partner;
use App\Models\User;
use App\Services\PartnerAccess;
use App\Services\WebSession;
use Illuminate\Http\Request;
use Illuminate\Session\SessionManager;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Multitenancy\Models\Tenant;
use Tests\TestCase;

class PartnerAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Tenant::current()->domain = 'unidadeditorial.es';
        $original = Partner::query()->where('slug', 'expansion')->sole();
        foreach (['marca', 'telva', 'unidadeditorial', 'diariomedico', 'elmundo'] as $slug) {
            $partner = $original->replicate();
            $partner->slug = $slug;
            $partner->save();
        }
    }

    #[DataProvider('allowedRoles')]
    public function test_internal_accounts_have_a_partner_catalogue_without_origin_dependencies(string $role): void
    {
        $request = $this->authenticatedRequest($role);
        $entries = resolve(PartnerAccess::class)->entries($request);
        $this->assertSame(['expansion', 'telva', 'marca', 'unidadeditorial', 'diariomedico', 'elmundo'], array_keys($entries));
        $this->assertSame('Unidad Editorial', $entries['unidadeditorial']['name']);
        $this->assertSame(Partner::query()->where('slug', 'marca')->sole()->id, $entries['marca']['partner_id']);
        $this->assertArrayNotHasKey('origin', $entries['marca']);
    }

    #[DataProvider('deniedRoles')]
    public function test_other_roles_do_not_have_a_catalogue(string $role): void
    {
        $this->assertSame([], resolve(PartnerAccess::class)->entries($this->authenticatedRequest($role)));
    }

    public function test_guests_password_only_and_revoked_sessions_cannot_choose_headers(): void
    {
        $request = Request::create('https://backoffice.example.test');
        $request->setLaravelSession(resolve(SessionManager::class)->driver());
        $request->setUserResolver(fn (): null => null);
        $this->assertSame([], resolve(PartnerAccess::class)->entries($request));

        $request = $this->authenticatedRequest('admin');
        $request->session()->forget(WebSession::MARKER);
        $this->assertSame([], resolve(PartnerAccess::class)->entries($request));

        $request = $this->authenticatedRequest('admin');
        $request->user('web')->increment('auth_version');
        $this->assertSame([], resolve(PartnerAccess::class)->entries($request));
    }

    public function test_another_tenant_does_not_get_ue_headers_even_with_the_same_ids(): void
    {
        $request = $this->authenticatedRequest('superadmin');
        Tenant::current()->domain = 'another.example';
        $this->assertSame([], resolve(PartnerAccess::class)->entries($request));
    }

    public function test_missing_and_ambiguous_partners_are_not_offered(): void
    {
        Partner::query()->where('slug', 'marca')->delete();
        Partner::query()->where('slug', 'telva')->sole()->replicate()->save();
        $entries = resolve(PartnerAccess::class)->entries($this->authenticatedRequest('admin'));
        $this->assertArrayNotHasKey('marca', $entries);
        $this->assertArrayNotHasKey('telva', $entries);
        $this->assertArrayHasKey('expansion', $entries);
    }

    public static function allowedRoles(): array
    {
        return [['admin'], ['financial'], ['superadmin']];
    }

    public static function deniedRoles(): array
    {
        return [['customer'], ['staff']];
    }

    private function authenticatedRequest(string $role): Request
    {
        $user = User::factory()->create(['role' => $role]);
        $this->actingAsWebUser($user);
        $request = Request::create('https://backoffice.example.test');
        $request->setLaravelSession(resolve(SessionManager::class)->driver());
        $request->setUserResolver(fn () => $user);

        return $request;
    }
}
