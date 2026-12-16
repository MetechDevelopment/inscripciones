<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Models\Partner;
use App\Models\User;
use App\Services\WebSession;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Spatie\Multitenancy\Models\Tenant;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

abstract class GlobalAuthenticationRevocationTest extends TestCase
{
    use DatabaseTransactions;

    protected const FIRST_HOST = 'inscripciones.expansion.com.test';

    protected const SECOND_HOST = 'inscripciones.marca.com.test';

    /** @param array<string, mixed> $attributes */
    protected function account(string $role = 'admin', array $attributes = []): User
    {
        return User::factory()->create($attributes + ['role' => $role, 'password' => Hash::make('password')]);
    }

    protected function login(User $user, string $host = self::FIRST_HOST): string
    {
        $this->travel(61)->seconds();
        $response = $this->browser($host)->loginWithCode($user)->assertRedirect('/dashboard');

        return $this->sessionId($response);
    }

    /** @param TestResponse<Response> $response */
    protected function sessionId(TestResponse $response): string
    {
        return $response->getCookie(session()->getName())->getValue();
    }

    /** @return array{email: string, password: string} */
    protected function credentials(User $user): array
    {
        return ['email' => $user->email, 'password' => 'password'];
    }

    protected function browser(string $host = self::FIRST_HOST, string $sessionId = ''): static
    {
        session()->flush();
        Auth::forgetGuards();
        Auth::shouldUse('web');

        return $this->withServerVariables(['HTTP_HOST' => $host])->withCookie(session()->getName(), $sessionId);
    }
}

pest()->extend(GlobalAuthenticationRevocationTest::class);

beforeEach(function (): void {

    $this->withHeaders([
        'User-Agent' => 'Trackit test browser',
        'Referer' => 'https://trackit.expomark.es/login',
    ]);

    $partner = Partner::query()->where('slug', 'expansion')->firstOrFail()->replicate();
    $partner->slug = 'marca';
    $partner->save();
});

test('explicit logout revokes both web sessions without revoking the api token', function (): void {
    $user = $this->account();
    $this->browser()->postJson('/api/v1/login', $this->credentials($user))->assertOk();
    $token = $user->tokens()->sole();
    $other = $this->account('financial');

    $first = $this->login($user);
    $second = $this->login($user, $this::SECOND_HOST);
    $unrelated = $this->login($other);
    expect($second)->not->toBe($first);
    $this->browser($this::FIRST_HOST, $first)->get('/account/password')->assertOk();
    $csrf = session()->token();
    $this->browser($this::SECOND_HOST, $second)->get('/account/password')->assertOk();

    $this->browser($this::FIRST_HOST, $first)->post('/logout')->assertRedirect('/')
        ->assertSessionMissing(WebSession::MARKER);
    $this->assertGuest();
    expect(session()->getId())->not->toBe($first)
        ->and(session()->token())->not->toBe($csrf);

    $this->browser($this::FIRST_HOST, $first)->get('/account/password')->assertRedirect('/login');
    $this->browser($this::SECOND_HOST, $second)->get('/account/password')->assertRedirect('/login');
    expect($user->fresh()->auth_version)->toBe(1);
    $this->browser($this::FIRST_HOST, $unrelated)->get('/account/password')->assertOk();
    expect($user->tokens()->whereKey($token->id)->exists())->toBeTrue();
});

test('an existing bearer token remains usable after web logout and role change', function (): void {
    $user = $this->account();
    $token = $this->browser()->postJson('/api/v1/login', $this->credentials($user))
        ->assertOk()->json('access_token');
    $first = $this->login($user);

    $this->browser($this::FIRST_HOST, $first)->post('/logout')->assertRedirect('/');
    $user->update(['role' => 'superadmin']);

    $this->browser()->withToken($token)->getJson('/api/v1/products')->assertOk();
});

test('credential changes revoke every session for the target only', function (string $change): void {
    $user = $this->account();
    $user->createToken('existing');

    $actor = $this->account('superadmin');
    $first = $this->login($user);
    $second = $this->login($user, $this::SECOND_HOST);
    $actorId = $this->login($actor);
    $newPassword = ['password' => 'replacement-password', 'password_confirmation' => 'replacement-password'];

    if ($change === 'own password') {
        $this->browser($this::FIRST_HOST, $first)->put('/account/password', $newPassword + [
            'current_password' => 'password',
        ])->assertRedirect('/login')->assertSessionHasNoErrors()->assertSessionMissing(WebSession::MARKER);
        $this->assertGuest();
    } else {
        $this->browser($this::FIRST_HOST, $actorId)->put('/users/'.$user->id, $user->only(['name', 'last_name', 'email']) + ['auth_version' => 999] + (
            $change === 'role' ? ['role' => 'customer'] : $newPassword
        ))->assertSessionHasNoErrors()->assertRedirect(route('users.show', $user));
    }

    $this->browser($this::FIRST_HOST, $first)->get('/account/password')->assertRedirect('/login');
    $this->browser($this::SECOND_HOST, $second)->get('/account/password')->assertRedirect('/login');
    $this->browser($this::FIRST_HOST, $actorId)->get('/account/password')->assertOk();
    expect($user->fresh()->auth_version)->toBe(1)
        ->and($user->tokens()->count())->toBe($change === 'role' ? 1 : 0);

    if ($change !== 'role') {
        $this->browser()->post('/login', $this->credentials($user))->assertSessionHasErrors('email');
        $this->browser()->loginWithCode($user, 'replacement-password')->assertRedirect('/dashboard');
    }
})->with('credentialChanges');

dataset('credentialChanges', function (): array {
    return [['own password'], ['admin password'], ['role']];
});

test('credentials and version are updated in one statement and roll back together', function (): void {
    $user = $this->account();
    $sessionId = $this->login($user);
    $connection = $user->getConnection();
    $connection->unprepared(<<<'SQL'
        CREATE TRIGGER require_auth_version
        BEFORE UPDATE OF password, role ON users
        WHEN NEW.auth_version != OLD.auth_version + 1
        BEGIN
            SELECT RAISE(ABORT, 'The same statement must advance auth_version');
        END
        SQL);
    $connection->beginTransaction();

    try {
        $user->update(['password' => Hash::make('temporary-password'), 'role' => 'financial']);
        expect($user->fresh()->auth_version)->toBe(1);
    } finally {
        $connection->rollBack();
    }

    $current = $user->fresh();
    expect($current->role)->toBe('admin')
        ->and(Hash::check('password', $current->password))->toBeTrue()
        ->and($current->auth_version)->toBe(0);
    $this->browser($this::FIRST_HOST, $sessionId)->get('/account/password')->assertOk();
});

test('updates from stale models do not lose increments or revoke for profile changes', function (): void {
    $user = $this->account();
    $stale = $user->fresh();
    $sessionId = $this->login($user);

    $user->update(['name' => 'Nuevo nombre', 'role' => 'admin']);
    $this->browser($this::FIRST_HOST, $sessionId)->get('/account/password')->assertOk();
    $user->update(['role' => 'financial']);
    $stale->update(['password' => Hash::make('replacement-password')]);

    expect($user->fresh()->auth_version)->toBe(2)
        ->and($user->fresh()->role)->toBe('financial');
});

test('livewire update endpoint rejects a revoked web session', function (): void {
    $user = $this->account();
    $id = $this->login($user);
    $user->update(['role' => 'financial']);

    $this->browser($this::FIRST_HOST, $id)->withCredentials()
        ->postJson(Livewire::getUpdateUri(), ['components' => []], ['X-Livewire' => 'true'])
        ->assertUnauthorized()->assertSessionMissing(WebSession::MARKER);
});

test('sessions for deleted users are cleared even on the guest login page', function (): void {
    $user = $this->account();
    $sessionId = $this->login($user);
    $user->delete();

    $this->browser($this::FIRST_HOST, $sessionId)->get('/login')->assertOk()
        ->assertSessionMissing(WebSession::MARKER)->assertSessionMissing(Auth::getName());
    $this->assertGuest();
});

test('user lookup failure closes the local session', function (): void {
    $user = $this->account();
    $sessionId = $this->login($user);
    Schema::rename('users', 'unavailable_users');

    $this->browser($this::FIRST_HOST, $sessionId)->withCredentials()->getJson('/account/password')->assertUnauthorized()
        ->assertSessionMissing(WebSession::MARKER)->assertSessionMissing(Auth::getName());
    $this->assertGuest();
    expect(DB::table('unavailable_users')->where('id', $user->id)->value('auth_version'))->toBe(0);
});

test('incomplete or mismatched markers cannot authorize actions', function (string $field, mixed $value): void {
    $user = $this->account();
    $this->actingAsWebUser($user);
    $marker = session()->get(WebSession::MARKER);
    $marker[$field] = $value;
    $this->withSession([WebSession::MARKER => $marker]);

    $this->postJson('/logout')->assertUnauthorized()->assertSessionMissing(WebSession::MARKER);
    $this->assertGuest();
    expect($user->fresh()->auth_version)->toBe(0);
})->with('badMarkers');

dataset('badMarkers', function (): array {
    return [['version', -1], ['version', null], ['tenant', 99], ['user', 99]];
});

test('same user id in another tenant does not share marker or revocation', function (): void {
    $firstTenant = Tenant::current();
    $user = $this->account();
    $first = $this->login($user);
    $browserInWrongTenant = $this->login($user);
    $otherTenant = clone $firstTenant;
    $otherTenant->id = 2;

    config(['database.connections.other_tenant' => config('database.connections.tenant')]);
    expect(Artisan::call('migrate', ['--database' => 'other_tenant', '--no-interaction' => true]))->toBe(0);
    $client = DB::table('clients')->first();
    $partner = DB::table('partners')->first();
    DB::connection('other_tenant')->table('clients')->insert((array) $client);
    DB::connection('other_tenant')->table('partners')->insert((array) $partner);
    config(['multitenancy.tenant_database_connection_name' => 'other_tenant']);
    $this->app->instance('currentTenant', $otherTenant);
    $other = $this->account(attributes: ['id' => $user->id]);
    expect($other->auth_version)->toBe(0);
    $second = $this->login($other);

    $this->browser($this::FIRST_HOST, $browserInWrongTenant)->get('/account/password')->assertRedirect('/login');
    expect($other->fresh()->auth_version)->toBe(0);

    config(['multitenancy.tenant_database_connection_name' => 'tenant']);
    $this->app->instance('currentTenant', $firstTenant);
    $this->browser($this::FIRST_HOST, $first)->post('/logout')->assertRedirect('/');
    expect($user->fresh()->auth_version)->toBe(1);

    config(['multitenancy.tenant_database_connection_name' => 'other_tenant']);
    $this->app->instance('currentTenant', $otherTenant);
    $this->browser($this::FIRST_HOST, $second)->get('/account/password')->assertOk();
    expect($other->fresh()->auth_version)->toBe(0);
});

test('alternative handlers stamp and revoke with the same contract', function (): void {
    Route::middleware('web')->group(function (): void {
        Route::post('/test-session/login', [AuthenticatedSessionController::class, 'store'])->middleware('guest');
        Route::post('/test-session/logout', [AuthenticatedSessionController::class, 'destroy'])->middleware('auth');
    });
    $user = $this->account();
    $first = $this->login($user);
    $this->travel(61)->seconds();
    $response = $this->browser($this::SECOND_HOST)->loginWithCode($user, uri: '/test-session/login')
        ->assertRedirect('/dashboard');
    $second = $this->sessionId($response);
    $this->browser($this::SECOND_HOST, $second)->get('/account/password')->assertOk();

    $this->browser($this::SECOND_HOST, $second)->post('/test-session/logout')->assertRedirect('/');
    $this->browser($this::FIRST_HOST, $first)->get('/account/password')->assertRedirect('/login');
    expect($user->fresh()->auth_version)->toBe(1);
});

test('a login that upgrades the hash stamps the committed version', function (): void {
    $user = $this->account();
    config(['hashing.bcrypt.rounds' => 6]);
    Hash::forgetDrivers();
    $originalHash = $user->password;
    $id = $this->login($user);

    expect($user->fresh()->password)->not->toBe($originalHash)
        ->and($user->fresh()->auth_version)->toBe(1);
    $this->browser($this::FIRST_HOST, $id)->get('/account/password')->assertOk();
});
