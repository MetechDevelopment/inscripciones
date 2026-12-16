<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Multitenancy\Models\Tenant;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

test('backoffice uses tenant theme independently of partner brand', function (): void {
    Tenant::current()->setAttribute('domain', 'unidadeditorial.es');

    $this->actingAsWebUser(User::factory()->create(['role' => 'admin']))
        ->get(route('users.index'))
        ->assertOk()
        ->assertSeeHtml('data-tenant="unidadeditorial.es"')
        ->assertSeeHtml('class="expansion h-full antialiased"');
});

test('login uses the same tenant theme', function (): void {
    Tenant::current()->setAttribute('domain', 'unidadeditorial.es');

    $this->get(route('login'))->assertOk()
        ->assertSeeHtml('data-tenant="unidadeditorial.es"');
});

test('other tenants do not receive unidad editorial theme', function (): void {
    Tenant::current()->setAttribute('domain', 'another.example');

    $this->get(route('login'))->assertOk()
        ->assertSeeHtml('data-tenant="another.example"')
        ->assertDontSeeHtml('data-tenant="unidadeditorial.es"');
});

test('layout can render without a current tenant', function (): void {
    $this->app->forgetInstance('currentTenant');

    $this->get(route('login'))->assertOk()
        ->assertSeeHtml('data-tenant=""');
});
