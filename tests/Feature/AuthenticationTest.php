<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Providers\RouteServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertOk()
            ->assertSeeText('Bienvenido de nuevo')
            ->assertSeeText('Paso 1 de 2')
            ->assertSeeText('Continuar')
            ->assertSeeHtml('autocomplete="current-password"')
            ->assertSeeHtml('data-flux-card')
            ->assertDontSeeHtml('name="remember"');
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create(['role' => 'admin']);

        $response = $this->loginWithCode($user);

        $this->assertAuthenticated();
        $response->assertRedirect(RouteServiceProvider::HOME);
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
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
    }
}
