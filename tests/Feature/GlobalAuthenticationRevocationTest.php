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
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Multitenancy\Models\Tenant;
use Tests\TestCase;

class GlobalAuthenticationRevocationTest extends TestCase
{
    use DatabaseTransactions;

    private const FIRST_HOST = 'inscripciones.expansion.com.test';

    private const SECOND_HOST = 'inscripciones.marca.com.test';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeaders([
            'User-Agent' => 'Trackit test browser',
            'Referer' => 'https://trackit.expomark.es/login',
        ]);

        $partner = Partner::query()->where('slug', 'expansion')->firstOrFail()->replicate();
        $partner->slug = 'marca';
        $partner->save();
    }

    public function test_explicit_logout_revokes_both_web_sessions_without_revoking_the_api_token(): void
    {
        $user = $this->account();
        $this->browser()->postJson('/api/v1/login', $this->credentials($user))->assertOk();
        $token = $user->tokens()->sole();
        $other = $this->account('financial');

        $first = $this->login($user);
        $second = $this->login($user, self::SECOND_HOST);
        $unrelated = $this->login($other);
        $this->assertNotSame($first, $second);
        $this->browser(self::FIRST_HOST, $first)->get('/account/password')->assertOk();
        $csrf = session()->token();
        $this->browser(self::SECOND_HOST, $second)->get('/account/password')->assertOk();

        $this->browser(self::FIRST_HOST, $first)->post('/logout')->assertRedirect('/')
            ->assertSessionMissing(WebSession::MARKER);
        $this->assertGuest();
        $this->assertNotSame($first, session()->getId());
        $this->assertNotSame($csrf, session()->token());

        $this->browser(self::FIRST_HOST, $first)->get('/account/password')->assertRedirect('/login');
        $this->browser(self::SECOND_HOST, $second)->get('/account/password')->assertRedirect('/login');
        $this->assertSame(1, $user->fresh()->auth_version);
        $this->browser(self::FIRST_HOST, $unrelated)->get('/account/password')->assertOk();
        $this->assertTrue($user->tokens()->whereKey($token->id)->exists());
    }

    public function test_an_existing_bearer_token_remains_usable_after_web_logout_and_role_change(): void
    {
        $user = $this->account();
        $token = $this->browser()->postJson('/api/v1/login', $this->credentials($user))
            ->assertOk()->json('access_token');
        $first = $this->login($user);

        $this->browser(self::FIRST_HOST, $first)->post('/logout')->assertRedirect('/');
        $user->update(['role' => 'superadmin']);

        $this->browser()->withToken($token)->getJson('/api/v1/products')->assertOk();
    }

    #[DataProvider('credentialChanges')]
    public function test_credential_changes_revoke_every_session_for_the_target_only(string $change): void
    {
        $user = $this->account();
        $user->createToken('existing');

        $actor = $this->account('superadmin');
        $first = $this->login($user);
        $second = $this->login($user, self::SECOND_HOST);
        $actorId = $this->login($actor);
        $newPassword = ['password' => 'replacement-password', 'password_confirmation' => 'replacement-password'];

        if ($change === 'own password') {
            $this->browser(self::FIRST_HOST, $first)->put('/account/password', $newPassword + [
                'current_password' => 'password',
            ])->assertRedirect('/login')->assertSessionHasNoErrors()->assertSessionMissing(WebSession::MARKER);
            $this->assertGuest();
        } else {
            $this->browser(self::FIRST_HOST, $actorId)->put('/users/'.$user->id, $user->only(['name', 'last_name', 'email']) + ['auth_version' => 999] + (
                $change === 'role' ? ['role' => 'customer'] : $newPassword
            ))->assertSessionHasNoErrors()->assertRedirect(route('users.show', $user));
        }

        $this->browser(self::FIRST_HOST, $first)->get('/account/password')->assertRedirect('/login');
        $this->browser(self::SECOND_HOST, $second)->get('/account/password')->assertRedirect('/login');
        $this->browser(self::FIRST_HOST, $actorId)->get('/account/password')->assertOk();
        $this->assertSame(1, $user->fresh()->auth_version);
        $this->assertSame($change === 'role' ? 1 : 0, $user->tokens()->count());

        if ($change !== 'role') {
            $this->browser()->post('/login', $this->credentials($user))->assertSessionHasErrors('email');
            $this->browser()->loginWithCode($user, 'replacement-password')->assertRedirect('/dashboard');
        }
    }

    public static function credentialChanges(): array
    {
        return [['own password'], ['admin password'], ['role']];
    }

    public function test_credentials_and_version_are_updated_in_one_statement_and_roll_back_together(): void
    {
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
            $this->assertSame(1, $user->fresh()->auth_version);
        } finally {
            $connection->rollBack();
        }

        $current = $user->fresh();
        $this->assertSame('admin', $current->role);
        $this->assertTrue(Hash::check('password', $current->password));
        $this->assertSame(0, $current->auth_version);
        $this->browser(self::FIRST_HOST, $sessionId)->get('/account/password')->assertOk();
    }

    public function test_updates_from_stale_models_do_not_lose_increments_or_revoke_for_profile_changes(): void
    {
        $user = $this->account();
        $stale = $user->fresh();
        $sessionId = $this->login($user);

        $user->update(['name' => 'Nuevo nombre', 'role' => 'admin']);
        $this->browser(self::FIRST_HOST, $sessionId)->get('/account/password')->assertOk();
        $user->update(['role' => 'financial']);
        $stale->update(['password' => Hash::make('replacement-password')]);

        $this->assertSame(2, $user->fresh()->auth_version);
        $this->assertSame('financial', $user->fresh()->role);
    }

    public function test_livewire_update_endpoint_rejects_a_revoked_web_session(): void
    {
        $user = $this->account();
        $id = $this->login($user);
        $user->update(['role' => 'financial']);

        $this->browser(self::FIRST_HOST, $id)->withCredentials()
            ->postJson(Livewire::getUpdateUri(), ['components' => []], ['X-Livewire' => 'true'])
            ->assertUnauthorized()->assertSessionMissing(WebSession::MARKER);
    }

    public function test_sessions_for_deleted_users_are_cleared_even_on_the_guest_login_page(): void
    {
        $user = $this->account();
        $sessionId = $this->login($user);
        $user->delete();

        $this->browser(self::FIRST_HOST, $sessionId)->get('/login')->assertOk()
            ->assertSessionMissing(WebSession::MARKER)->assertSessionMissing(Auth::getName());
        $this->assertGuest();
    }

    public function test_user_lookup_failure_closes_the_local_session(): void
    {
        $user = $this->account();
        $sessionId = $this->login($user);
        Schema::rename('users', 'unavailable_users');

        $this->browser(self::FIRST_HOST, $sessionId)->withCredentials()->getJson('/account/password')->assertUnauthorized()
            ->assertSessionMissing(WebSession::MARKER)->assertSessionMissing(Auth::getName());
        $this->assertGuest();
        $this->assertSame(0, DB::table('unavailable_users')->where('id', $user->id)->value('auth_version'));
    }

    #[DataProvider('badMarkers')]
    public function test_incomplete_or_mismatched_markers_cannot_authorize_actions(string $field, mixed $value): void
    {
        $user = $this->account();
        $this->actingAsWebUser($user);
        $marker = session()->get(WebSession::MARKER);
        $marker[$field] = $value;
        $this->withSession([WebSession::MARKER => $marker]);

        $this->postJson('/logout')->assertUnauthorized()->assertSessionMissing(WebSession::MARKER);
        $this->assertGuest();
        $this->assertSame(0, $user->fresh()->auth_version);
    }

    public static function badMarkers(): array
    {
        return [['version', -1], ['version', null], ['tenant', 99], ['user', 99]];
    }

    public function test_same_user_id_in_another_tenant_does_not_share_marker_or_revocation(): void
    {
        $firstTenant = Tenant::current();
        $user = $this->account();
        $first = $this->login($user);
        $browserInWrongTenant = $this->login($user);
        $otherTenant = clone $firstTenant;
        $otherTenant->id = 2;

        config(['database.connections.other_tenant' => config('database.connections.tenant')]);
        $this->assertSame(0, Artisan::call('migrate', ['--database' => 'other_tenant', '--no-interaction' => true]));
        $client = DB::table('clients')->first();
        $partner = DB::table('partners')->first();
        DB::connection('other_tenant')->table('clients')->insert((array) $client);
        DB::connection('other_tenant')->table('partners')->insert((array) $partner);
        config(['multitenancy.tenant_database_connection_name' => 'other_tenant']);
        $this->app->instance('currentTenant', $otherTenant);
        $other = $this->account(attributes: ['id' => $user->id]);
        $this->assertSame(0, $other->auth_version);
        $second = $this->login($other);

        $this->browser(self::FIRST_HOST, $browserInWrongTenant)->get('/account/password')->assertRedirect('/login');
        $this->assertSame(0, $other->fresh()->auth_version);

        config(['multitenancy.tenant_database_connection_name' => 'tenant']);
        $this->app->instance('currentTenant', $firstTenant);
        $this->browser(self::FIRST_HOST, $first)->post('/logout')->assertRedirect('/');
        $this->assertSame(1, $user->fresh()->auth_version);

        config(['multitenancy.tenant_database_connection_name' => 'other_tenant']);
        $this->app->instance('currentTenant', $otherTenant);
        $this->browser(self::FIRST_HOST, $second)->get('/account/password')->assertOk();
        $this->assertSame(0, $other->fresh()->auth_version);
    }

    public function test_alternative_handlers_stamp_and_revoke_with_the_same_contract(): void
    {
        Route::middleware('web')->group(function (): void {
            Route::post('/test-session/login', [AuthenticatedSessionController::class, 'store'])->middleware('guest');
            Route::post('/test-session/logout', [AuthenticatedSessionController::class, 'destroy'])->middleware('auth');
        });
        $user = $this->account();
        $first = $this->login($user);
        $this->travel(61)->seconds();
        $response = $this->browser(self::SECOND_HOST)->loginWithCode($user, uri: '/test-session/login')
            ->assertRedirect('/dashboard');
        $second = $this->sessionId($response);
        $this->browser(self::SECOND_HOST, $second)->get('/account/password')->assertOk();

        $this->browser(self::SECOND_HOST, $second)->post('/test-session/logout')->assertRedirect('/');
        $this->browser(self::FIRST_HOST, $first)->get('/account/password')->assertRedirect('/login');
        $this->assertSame(1, $user->fresh()->auth_version);
    }

    public function test_a_login_that_upgrades_the_hash_stamps_the_committed_version(): void
    {
        $user = $this->account();
        config(['hashing.bcrypt.rounds' => 6]);
        Hash::forgetDrivers();
        $originalHash = $user->password;
        $id = $this->login($user);

        $this->assertNotSame($originalHash, $user->fresh()->password);
        $this->assertSame(1, $user->fresh()->auth_version);
        $this->browser(self::FIRST_HOST, $id)->get('/account/password')->assertOk();
    }

    /** @param array<string, mixed> $attributes */
    private function account(string $role = 'admin', array $attributes = []): User
    {
        return User::factory()->create($attributes + ['role' => $role, 'password' => Hash::make('password')]);
    }

    private function login(User $user, string $host = self::FIRST_HOST): string
    {
        $this->travel(61)->seconds();
        $response = $this->browser($host)->loginWithCode($user)->assertRedirect('/dashboard');

        return $this->sessionId($response);
    }

    private function sessionId(TestResponse $response): string
    {
        return $response->getCookie(session()->getName())->getValue();
    }

    /** @return array{email: string, password: string} */
    private function credentials(User $user): array
    {
        return ['email' => $user->email, 'password' => 'password'];
    }

    private function browser(string $host = self::FIRST_HOST, string $sessionId = ''): static
    {
        session()->flush();
        Auth::forgetGuards();
        Auth::shouldUse('web');

        return $this->withServerVariables(['HTTP_HOST' => $host])->withCookie(session()->getName(), $sessionId);
    }
}
