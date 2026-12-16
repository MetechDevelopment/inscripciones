<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(DatabaseTransactions::class);

beforeEach(function (): void {

    $this->withHeaders([
        'User-Agent' => 'Trackit test browser',
        'Referer' => 'https://trackit.expomark.es/login',
    ]);
});

test('customer with a historical password cannot log in on web or api', function (): void {
    $user = User::factory()->create(['role' => 'customer']);
    $originalHash = $user->password;
    $credentials = ['email' => $user->email, 'password' => 'password'];

    $this->post('/login', $credentials)->assertSessionHasErrors('email');
    $this->assertGuest();
    $this->postJson('/api/v1/login', $credentials)->assertUnprocessable()->assertJsonValidationErrors(['email']);

    expect($user->fresh()->password)->toBe($originalHash)
        ->and($user->tokens()->count())->toBe(0);
});

test('customer without a password cannot log in', function (): void {
    $user = User::factory()->create(['role' => 'customer', 'password' => null]);

    $this->postJson('/api/v1/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertUnprocessable()->assertJsonValidationErrors(['email']);

    $this->assertGuest();
});

test('historical customer session is closed before a protected request', function (): void {
    $user = User::factory()->create(['role' => 'customer']);

    $this->withSession([Auth::getName() => $user->id])
        ->get('/account/password')->assertRedirect('/login');
    $this->assertGuest();
    $this->get('/login')->assertOk();
});

test('login clears a historical customer session without redirecting to dashboard', function (): void {
    $user = User::factory()->create(['role' => 'customer']);

    $this->withSession([Auth::getName() => $user->id])->get('/login')->assertOk();

    $this->assertGuest();
});

test('historical customer remember cookie does not restore access', function (): void {
    $user = User::factory()->create(['role' => 'customer']);
    $cookie = $user->id.'|'.$user->remember_token.'|'.$user->password;

    $this->withCookie(Auth::getRecallerName(), $cookie)
        ->get('/account/password')->assertRedirect('/login');

    $this->assertGuest();
    $this->get('/login')->assertOk();
});

test('historical customer token is rejected without deleting it', function (): void {
    $user = User::factory()->create(['role' => 'customer']);
    $token = $user->createToken('historical');

    $this->withToken($token->plainTextToken)->getJson('/api/v1/products')->assertUnauthorized();

    expect($user->tokens()->whereKey($token->accessToken->id)->exists())->toBeTrue();
});

test('internal accounts can log in on web and api', function (string $role): void {
    $user = User::factory()->create(['role' => $role]);
    $credentials = ['email' => $user->email, 'password' => 'password'];

    $this->loginWithCode($user)->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user);
    $this->get(route('account.password.edit'))->assertOk();
    Auth::guard('web')->logout();

    $this->postJson('/api/v1/login', $credentials)
        ->assertOk()->assertJsonStructure(['status', 'access_token'])->assertJsonPath('status', 'OK')->assertJsonMissingPath('user');
})->with('internalRoles');

test('staff cannot log in on web or restore a historical web session', function (): void {
    $user = User::factory()->create(['role' => 'staff']);
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors('email');
    $this->assertGuest();

    $this->withSession([Auth::getName() => $user->id])
        ->get('/account/password')->assertRedirect('/login');
    $this->assertGuest();
    $this->withSession([Auth::getName() => $user->id])->get('/login')->assertOk();
    $this->assertGuest();
});

test('staff remember cookie cannot restore web access', function (): void {
    $user = User::factory()->create(['role' => 'staff']);
    $cookie = $user->id.'|'.$user->remember_token.'|'.$user->password;

    $this->withCookie(Auth::getRecallerName(), $cookie)
        ->get('/account/password')->assertRedirect('/login');

    $this->assertGuest();
});

test('staff cannot change its own password on web', function (): void {
    $user = User::factory()->create(['role' => 'staff']);
    $originalHash = $user->password;
    $this->actingAsWebUser($user)->put('/account/password', [
        'current_password' => 'password',
        'password' => 'replacement-password',
        'password_confirmation' => 'replacement-password',
    ])->assertRedirect('/login');

    expect($user->fresh()->password)->toBe($originalHash);
    $this->assertGuest();
});

test('historical staff web session cannot authenticate to the stateful api', function (): void {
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
});

test('staff can use a real token issued by api login', function (): void {
    $user = User::factory()->create(['role' => 'staff']);
    $response = $this->postJson('/api/v1/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertOk();

    $this->withToken($response->json('access_token'))->getJson('/api/v1/products')->assertOk();
});

test('financial login does not grant staff api permissions', function (): void {
    $user = User::factory()->create(['role' => 'financial']);
    $response = $this->postJson('/api/v1/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertOk();

    $this->withToken($response->json('access_token'))->getJson('/api/v1/products')->assertUnauthorized();
});

dataset('internalRoles', function (): array {
    return [
        'admin' => ['admin'],
        'superadmin' => ['superadmin'],
        'financial' => ['financial'],
    ];
});
