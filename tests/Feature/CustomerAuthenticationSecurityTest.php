<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CustomerAuthenticationSecurityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeaders([
            'User-Agent' => 'Trackit test browser',
            'Referer' => 'https://trackit.expomark.es/login',
        ]);
    }

    use DatabaseTransactions;

    public function test_customer_with_a_historical_password_cannot_log_in_on_web_or_api(): void
    {
        $user = User::factory()->create(['role' => 'customer']);
        $originalHash = $user->password;
        $credentials = ['email' => $user->email, 'password' => 'password'];

        $this->post('/login', $credentials)->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->postJson('/api/v1/login', $credentials)->assertUnprocessable()->assertJsonValidationErrors(['email']);

        $this->assertSame($originalHash, $user->fresh()->password);
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_customer_without_a_password_cannot_log_in(): void
    {
        $user = User::factory()->create(['role' => 'customer', 'password' => null]);

        $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email']);

        $this->assertGuest();
    }

    public function test_historical_customer_session_is_closed_before_a_protected_request(): void
    {
        $user = User::factory()->create(['role' => 'customer']);

        $this->withSession([Auth::getName() => $user->id])
            ->get('/account/password')->assertRedirect('/login');
        $this->assertGuest();
        $this->get('/login')->assertOk();
    }

    public function test_login_clears_a_historical_customer_session_without_redirecting_to_dashboard(): void
    {
        $user = User::factory()->create(['role' => 'customer']);

        $this->withSession([Auth::getName() => $user->id])->get('/login')->assertOk();

        $this->assertGuest();
    }

    public function test_historical_customer_remember_cookie_does_not_restore_access(): void
    {
        $user = User::factory()->create(['role' => 'customer']);
        $cookie = $user->id.'|'.$user->remember_token.'|'.$user->password;

        $this->withCookie(Auth::getRecallerName(), $cookie)
            ->get('/account/password')->assertRedirect('/login');

        $this->assertGuest();
        $this->get('/login')->assertOk();
    }

    public function test_historical_customer_token_is_rejected_without_deleting_it(): void
    {
        $user = User::factory()->create(['role' => 'customer']);
        $token = $user->createToken('historical');

        $this->withToken($token->plainTextToken)->getJson('/api/v1/products')->assertUnauthorized();

        $this->assertTrue($user->tokens()->whereKey($token->accessToken->id)->exists());
    }

    #[DataProvider('internalRoles')]
    public function test_internal_accounts_can_log_in_on_web_and_api(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $credentials = ['email' => $user->email, 'password' => 'password'];

        $this->loginWithCode($user)->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->get(route('account.password.edit'))->assertOk();
        Auth::guard('web')->logout();

        $this->postJson('/api/v1/login', $credentials)
            ->assertOk()->assertJsonStructure(['status', 'access_token'])->assertJsonPath('status', 'OK')->assertJsonMissingPath('user');
    }

    public function test_staff_cannot_log_in_on_web_or_restore_a_historical_web_session(): void
    {
        $user = User::factory()->create(['role' => 'staff']);
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->withSession([Auth::getName() => $user->id])
            ->get('/account/password')->assertRedirect('/login');
        $this->assertGuest();
        $this->withSession([Auth::getName() => $user->id])->get('/login')->assertOk();
        $this->assertGuest();
    }

    public function test_staff_remember_cookie_cannot_restore_web_access(): void
    {
        $user = User::factory()->create(['role' => 'staff']);
        $cookie = $user->id.'|'.$user->remember_token.'|'.$user->password;

        $this->withCookie(Auth::getRecallerName(), $cookie)
            ->get('/account/password')->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_staff_cannot_change_its_own_password_on_web(): void
    {
        $user = User::factory()->create(['role' => 'staff']);
        $originalHash = $user->password;
        $this->actingAsWebUser($user)->put('/account/password', [
            'current_password' => 'password',
            'password' => 'replacement-password',
            'password_confirmation' => 'replacement-password',
        ])->assertRedirect('/login');

        $this->assertSame($originalHash, $user->fresh()->password);
        $this->assertGuest();
    }

    public function test_historical_staff_web_session_cannot_authenticate_to_the_stateful_api(): void
    {
        $user = User::factory()->create(['role' => 'staff']);
        config(['sanctum.stateful' => ['localhost']]);
        $sessionKey = Auth::getName();
        $this->withSession([$sessionKey => $user->id]);
        $session = $this->app->make(Session::class);
        $session->save();

        $this->withCredentials()
            ->withCookie($session->getName(), $session->getId())
            ->getJson('/api/v1/products', ['Origin' => 'http://localhost', 'Referer' => 'http://localhost'])
            ->assertUnauthorized()
            ->assertCookie($session->getName())
            ->assertSessionMissing($sessionKey);
    }

    public function test_staff_can_use_a_real_token_issued_by_api_login(): void
    {
        $user = User::factory()->create(['role' => 'staff']);
        $response = $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertOk();

        $this->withToken($response->json('access_token'))->getJson('/api/v1/products')->assertOk();
    }

    public function test_financial_login_does_not_grant_staff_api_permissions(): void
    {
        $user = User::factory()->create(['role' => 'financial']);
        $response = $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertOk();

        $this->withToken($response->json('access_token'))->getJson('/api/v1/products')->assertUnauthorized();
    }

    public static function internalRoles(): array
    {
        return [
            'admin' => ['admin'],
            'superadmin' => ['superadmin'],
            'financial' => ['financial'],
        ];
    }
}
