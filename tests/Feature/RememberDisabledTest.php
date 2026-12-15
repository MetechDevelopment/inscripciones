<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RememberDisabledTest extends TestCase
{
    use DatabaseTransactions;

    public function test_login_does_not_offer_remember_me(): void
    {
        $this->get('/login')->assertOk()->assertDontSeeHtml('name="remember"');
    }

    #[DataProvider('internalRoles')]
    public function test_injected_remember_parameter_does_not_create_a_persistent_login(string $role): void
    {
        $user = User::factory()->create(['role' => $role, 'remember_token' => null]);

        $this->loginWithCode($user, extra: ['remember' => true])
            ->assertRedirect('/dashboard')->assertCookieMissing($this->recallerName());

        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->fresh()->remember_token);
    }

    #[DataProvider('internalRoles')]
    public function test_historical_internal_remember_cookie_cannot_authenticate(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $cookie = $user->id.'|'.$user->remember_token.'|'.$user->password;

        $this->withCookie($this->recallerName(), $cookie)
            ->get('/account/password')
            ->assertRedirect('/login')
            ->assertCookieExpired($this->recallerName());

        $this->assertGuest();
    }

    public function test_historical_remember_cookie_does_not_redirect_a_guest_away_from_login(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $cookie = $user->id.'|'.$user->remember_token.'|'.$user->password;

        $this->withCookie($this->recallerName(), $cookie)
            ->get('/login')->assertOk()->assertCookieExpired($this->recallerName());

        $this->assertGuest();
    }

    public function test_programmatic_login_cannot_enable_remember_me(): void
    {
        $user = User::factory()->create(['role' => 'admin', 'remember_token' => null]);

        Auth::guard('web')->login($user, true);

        $this->assertAuthenticatedAs($user);
        $this->assertFalse(Cookie::hasQueued($this->recallerName()));
        $this->assertNull($user->fresh()->remember_token);

        $this->get('/account/password')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_historical_session_is_revoked_and_old_remember_cookie_is_expired(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $cookie = $user->id.'|'.$user->remember_token.'|'.$user->password;

        $this->withSession(['login_web_'.sha1(SessionGuard::class) => $user->id])
            ->withCookie($this->recallerName(), $cookie)
            ->get('/account/password')->assertRedirect('/login')->assertCookieExpired($this->recallerName())
            ->assertSessionMissing('login_web_'.sha1(SessionGuard::class));

        $this->assertGuest();
    }

    public function test_api_login_and_token_access_remain_unchanged(): void
    {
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

        $this->assertSame(1, $user->tokens()->count());
    }

    public static function internalRoles(): array
    {
        return [
            'admin' => ['admin'],
            'financial' => ['financial'],
            'superadmin' => ['superadmin'],
        ];
    }

    private function recallerName(): string
    {
        return 'remember_web_'.sha1(SessionGuard::class);
    }
}
