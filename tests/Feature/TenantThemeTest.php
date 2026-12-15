<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Multitenancy\Models\Tenant;
use Tests\TestCase;

class TenantThemeTest extends TestCase
{
    use RefreshDatabase;

    public function test_backoffice_uses_tenant_theme_independently_of_partner_brand(): void
    {
        Tenant::current()->setAttribute('domain', 'unidadeditorial.es');

        $this->actingAsWebUser(User::factory()->create(['role' => 'admin']))
            ->get(route('users.index'))
            ->assertOk()
            ->assertSeeHtml('data-tenant="unidadeditorial.es"')
            ->assertSeeHtml('class="expansion h-full antialiased"');
    }

    public function test_login_uses_the_same_tenant_theme(): void
    {
        Tenant::current()->setAttribute('domain', 'unidadeditorial.es');

        $this->get(route('login'))->assertOk()
            ->assertSeeHtml('data-tenant="unidadeditorial.es"');
    }

    public function test_other_tenants_do_not_receive_unidad_editorial_theme(): void
    {
        Tenant::current()->setAttribute('domain', 'another.example');

        $this->get(route('login'))->assertOk()
            ->assertSeeHtml('data-tenant="another.example"')
            ->assertDontSeeHtml('data-tenant="unidadeditorial.es"');
    }

    public function test_layout_can_render_without_a_current_tenant(): void
    {
        $this->app->forgetInstance('currentTenant');

        $this->get(route('login'))->assertOk()
            ->assertSeeHtml('data-tenant=""');
    }
}
