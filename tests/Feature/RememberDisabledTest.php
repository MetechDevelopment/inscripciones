<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Tests\TestCase;

abstract class RememberDisabledTest extends TestCase
{
    use DatabaseTransactions;

    protected function recallerName(): string
    {
        return 'remember_web_'.sha1(SessionGuard::class);
    }
}

pest()->extend(RememberDisabledTest::class);

test('login does not offer remember me', function (): void {
    $this->get('/login')->assertOk()->assertDontSeeHtml('name="remember"');
});

test('injected remember parameter does not create a persistent login', function (string $role): void {
    $user = User::factory()->create(['role' => $role, 'remember_token' => null]);

    $this->loginWithCode($user, extra: ['remember' => true])
        ->assertRedirect('/dashboard')->assertCookieMissing($this->recallerName());

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->remember_token)->toBeNull();
})->with('internalRoles');

test('historical internal remember cookie cannot authenticate', function (string $role): void {
    $user = User::factory()->create(['role' => $role]);
    $cookie = $user->id.'|'.$user->remember_token.'|'.$user->password;

    $this->withCookie($this->recallerName(), $cookie)
        ->get('/account/password')
        ->assertRedirect('/login')
        ->assertCookieExpired($this->recallerName());

    $this->assertGuest();
})->with('internalRoles');

test('historical remember cookie does not redirect a guest away from login', function (): void {
    $user = User::factory()->create(['role' => 'admin']);
    $cookie = $user->id.'|'.$user->remember_token.'|'.$user->password;

    $this->withCookie($this->recallerName(), $cookie)
        ->get('/login')->assertOk()->assertCookieExpired($this->recallerName());

    $this->assertGuest();
});

test('programmatic login cannot enable remember me', function (): void {
    $user = User::factory()->create(['role' => 'admin', 'remember_token' => null]);

    Auth::guard('web')->login($user, true);

    $this->assertAuthenticatedAs($user);
    expect(Cookie::hasQueued($this->recallerName()))->toBeFalse()
        ->and($user->fresh()->remember_token)->toBeNull();

    $this->get('/account/password')->assertRedirect('/login');
    $this->assertGuest();
});

test('historical session is revoked and old remember cookie is expired', function (): void {
    $user = User::factory()->create(['role' => 'admin']);
    $cookie = $user->id.'|'.$user->remember_token.'|'.$user->password;

    $this->withSession(['login_web_'.sha1(SessionGuard::class) => $user->id])
        ->withCookie($this->recallerName(), $cookie)
        ->get('/account/password')->assertRedirect('/login')->assertCookieExpired($this->recallerName())
        ->assertSessionMissing('login_web_'.sha1(SessionGuard::class));

    $this->assertGuest();
});

test('api login and token access remain unchanged', function (): void {
    $user = User::factory()->create(['role' => 'staff']);
    $response = $this->withHeaders([
        'User-Agent' => 'Trackit test browser',
        'Referer' => 'https://trackit.expomark.es/login',
    ])->postJson('/api/v1/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertOk()->assertJsonStructure(['access_token']);

    $this->withToken($response->json('access_token'))
        ->getJson('/api/v1/products')->assertOk();

    expect($user->tokens()->count())->toBe(1);
});

dataset('internalRoles', function (): array {
    return [
        'admin' => ['admin'],
        'financial' => ['financial'],
        'superadmin' => ['superadmin'],
    ];
});
