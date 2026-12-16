<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Providers\RouteServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

test('login screen can be rendered', function (): void {
    $response = $this->get('/login');

    $response->assertOk()
        ->assertSeeText('Bienvenido de nuevo')
        ->assertSeeText('Paso 1 de 2')
        ->assertSeeText('Continuar')
        ->assertSeeHtml('autocomplete="current-password"')
        ->assertSeeHtml('data-flux-card')
        ->assertDontSeeHtml('name="remember"');
});

test('users can authenticate using the login screen', function (): void {
    $user = User::factory()->create(['role' => 'admin']);

    $response = $this->loginWithCode($user);

    $this->assertAuthenticated();
    $response->assertRedirect(RouteServiceProvider::HOME);
});

test('users can not authenticate with invalid password', function (): void {
    $user = User::factory()->create(['role' => 'admin']);

    $this->from('/login')->post('/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
    ])->assertRedirect('/login')->assertSessionHasErrors('email');

    $this->get('/login')->assertOk()
        ->assertSeeText(__('auth.failed'))
        ->assertSeeHtml('value="'.$user->email.'"')
        ->assertDontSeeHtml('value="wrong-password"');
    $this->assertGuest();
});
