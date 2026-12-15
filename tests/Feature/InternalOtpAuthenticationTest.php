<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\InternalOneTimePassword;
use App\Models\MailSafetyCounter;
use App\Models\User;
use App\Notifications\InternalLoginCode;
use App\Services\InternalOtp;
use App\Services\MailSafetyLimits;
use App\Services\WebSession;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Spatie\Multitenancy\Models\Tenant;
use Tests\TestCase;

class InternalOtpAuthenticationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    #[DataProvider('roles')]
    public function test_password_only_creates_a_challenge_and_never_authenticates(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $this->begin($user);
        $this->assertGuest();
        $this->assertNull(session(WebSession::MARKER));
        $this->get('/account/password')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertSame(0, $user->tokens()->count());
        Notification::assertSentTo($user, InternalLoginCode::class);
    }

    public function test_valid_code_authenticates_once_and_rotates_session_and_csrf(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->begin($user);
        $id = session()->getId();
        $csrf = session()->token();
        $code = $this->code($user);
        $otp = InternalOneTimePassword::query()->sole();
        $this->assertNotSame($code, $otp->password);
        $this->assertTrue(Hash::check($code, $otp->password));
        $this->assertArrayNotHasKey('password', $otp->toArray());
        $this->get('/login/code')->assertOk()->assertSeeHtml('autocomplete="one-time-code"')
            ->assertSeeText('Revisa tu correo')
            ->assertSeeText('Paso 2 de 2')
            ->assertSeeText('Verificar y entrar')
            ->assertSeeHtml('aria-describedby="code-hint"')
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->post('/login/code', ['code' => $code])->assertRedirect('/dashboard')
            ->assertSessionMissing(InternalOtp::CHALLENGE);
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($id, session()->getId());
        $this->assertNotSame($csrf, session()->token());
        $this->assertSame(0, InternalOneTimePassword::query()->count());
        $this->get('/account/password')->assertOk();
        Auth::forgetGuards();
        session()->invalidate();
        $this->withCookie(session()->getName(), session()->getId());
        $this->post('/login/code', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_code_without_a_password_challenge_cannot_log_in(): void
    {
        $this->get('/login/code')->assertRedirect('/login');
        $this->post('/login/code', ['code' => '123456'])->assertSessionHasErrors('code')
            ->assertSessionMissing('_old_input.code');
        $this->assertGuest();
        Notification::assertNothingSent();
    }

    public function test_invalid_password_and_customer_or_staff_do_not_send_codes(): void
    {
        foreach (['customer', 'staff', 'admin'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->post('/login', ['email' => $user->email, 'password' => $role === 'admin' ? 'wrong' : 'password'])
                ->assertSessionHasErrors('email');
            $this->assertGuest();
        }

        Notification::assertNothingSent();
        $this->assertSame(0, InternalOneTimePassword::query()->count());
    }

    public function test_incorrect_codes_are_counted_and_five_attempts_lock_the_challenge(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->begin($user);
        $code = $this->code($user);
        $wrong = $code === '000000' ? '999999' : '000000';

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login/code', ['code' => $wrong])->assertSessionHasErrors('code')
                ->assertSessionMissing('_old_input.code');
        }

        $this->get('/login/code')->assertOk()
            ->assertSeeText('El código no es válido o ha caducado.')
            ->assertDontSeeHtml('value="'.$wrong.'"');
        $this->assertSame(5, InternalOneTimePassword::query()->sole()->attempts);
        $this->post('/login/code', ['code' => $code])->assertSessionHasErrors('code');
        $this->travel(61)->seconds();
        $this->post('/login/code/resend')->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_resend_invalidates_the_previous_code_without_resetting_attempts(): void
    {
        $user = User::factory()->create(['role' => 'financial']);
        $this->begin($user);
        $oldCode = $this->code($user);
        $wrong = $oldCode === '000000' ? '999999' : '000000';
        $this->post('/login/code', ['code' => $wrong])->assertSessionHasErrors('code');
        $this->post('/login/code/resend')->assertSessionHasErrors('code');
        $this->travel(61)->seconds();
        $this->post('/login/code/resend')->assertRedirect('/login/code');
        $newCode = $this->code($user);
        $this->get('/login/code')->assertOk()->assertSeeText('Te hemos enviado un nuevo código.')
            ->assertSeeHtml('role="status"');
        $this->assertSame(1, InternalOneTimePassword::query()->sole()->attempts);
        $this->assertSame(2, InternalOneTimePassword::query()->sole()->sends);

        $this->assertNotSame($oldCode, $newCode);
        $this->post('/login/code', ['code' => $oldCode])->assertSessionHasErrors('code');

        $this->post('/login/code', ['code' => $newCode])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_expired_code_is_rejected_but_can_be_resent_within_the_challenge_window(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->begin($user);
        $code = $this->code($user);
        $this->travel(121)->seconds();
        $this->post('/login/code', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post('/login/code/resend')->assertRedirect('/login/code');
        $this->post('/login/code', ['code' => $this->code($user)])->assertRedirect('/dashboard');
    }

    #[DataProvider('changes')]
    public function test_challenge_cannot_survive_identity_origin_or_session_changes(string $change): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->begin($user);
        $code = $this->code($user);

        match ($change) {
            'password' => $user->update(['password' => Hash::make('new-password')]),
            'role' => $user->update(['role' => 'financial']),
            'email' => $user->update(['email' => 'changed@example.test']),
            'tenant' => $this->app->instance('currentTenant', tap(clone Tenant::current(), function (Tenant $tenant): void {
                $tenant->id = 999;
            })),
            'origin' => $this->withServerVariables(['HTTP_HOST' => 'inscripciones.marca.com.test']),
            'session' => session()->regenerate(true),
            'logout' => resolve(WebSession::class)->revoke($user),
            default => $this->fail('Unknown challenge mutation.'),
        };

        if ($change === 'session') {
            $this->withCookie(session()->getName(), session()->getId());
        }

        $this->post($change === 'origin' ? 'https://inscripciones.marca.com.test/login/code' : '/login/code', ['code' => $code])
            ->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->assertNull(session(WebSession::MARKER));
    }

    public function test_another_accounts_code_cannot_complete_the_pending_login(): void
    {
        $first = User::factory()->create(['role' => 'admin']);
        $second = User::factory()->create(['role' => 'admin']);
        $this->begin($first);
        $firstCode = $this->code($first);
        $this->begin($second);
        $secondCode = $this->code($second);
        InternalOneTimePassword::query()->where('authenticatable_id', $second->id)
            ->update(['password' => Hash::make($firstCode === '000000' ? '999999' : '000000')]);
        $this->post('/login/code', ['code' => $firstCode])->assertSessionHasErrors('code');
        $this->assertGuest();
        InternalOneTimePassword::query()->where('authenticatable_id', $second->id)
            ->update(['password' => Hash::make($secondCode)]);
        $this->post('/login/code', ['code' => $secondCode])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($second);
    }

    public function test_ip_delivery_limit_prevents_issuing_another_challenge(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $key = 'otp-delivery-ip:'.hash('sha256', '127.0.0.1');

        for ($i = 0; $i < 30; $i++) {
            RateLimiter::hit($key, 900);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('code');
        $this->assertGuest();
        Notification::assertNothingSent();
    }

    public function test_challenge_expires_after_fifteen_minutes_even_if_a_code_was_resent(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->begin($user);
        $this->travel(14)->minutes();
        $this->post('/login/code/resend')->assertRedirect('/login/code');
        $this->travel(61)->seconds();
        $this->post('/login/code', ['code' => $this->code($user)])->assertSessionHasErrors('code');
        $this->post('/login/code/resend')->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    public function test_resend_and_new_password_requests_share_the_delivery_limit(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->begin($user);
        $this->travel(61)->seconds();

        for ($i = 0; $i < 4; $i++) {
            $this->post('/login/code/resend')->assertRedirect('/login/code');
            $this->travel(61)->seconds();
        }

        $this->post('/login/code/resend')->assertSessionHasErrors('code');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('code');
        Notification::assertSentToTimes($user, InternalLoginCode::class, 5);
        $this->assertGuest();
    }

    public function test_successful_login_does_not_reset_the_recipient_mail_cooldown(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->begin($user);
        $this->post('/login/code', ['code' => $this->code($user)])->assertRedirect('/dashboard');
        $this->post('/logout')->assertRedirect('/');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->travel(61)->seconds();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/login/code');
    }

    public function test_api_budget_does_not_block_internal_login_codes(): void
    {
        Notification::swap(new ChannelManager($this->app));
        config(['mail_limits.mail_per_minute' => 1]);
        resolve(MailSafetyLimits::class)->reserveMail();
        $user = User::factory()->create(['role' => 'admin']);
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/login/code')->assertSessionHas(InternalOtp::CHALLENGE)->assertSessionHasNoErrors();
        $this->assertGuest();
        $this->assertFalse(InternalOneTimePassword::query()->sole()->isExpired());
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $this->assertCount(1, $transport->messages());
        $this->assertSame(1, MailSafetyCounter::query()->findOrFail('mail-hour')->hits);
    }

    public function test_global_storage_failure_blocks_otp_and_invalidates_the_pending_challenge(): void
    {
        Notification::swap(new ChannelManager($this->app));
        Schema::connection('landlord')->drop('mail_safety_counters');
        $user = User::factory()->create(['role' => 'admin']);
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email')->assertSessionMissing(InternalOtp::CHALLENGE);
        $this->assertGuest();
        $this->assertTrue(InternalOneTimePassword::query()->sole()->isExpired());
    }

    public function test_mail_failure_does_not_authenticate_and_invalidates_the_pending_challenge(): void
    {
        Notification::shouldReceive('sendNow')->once()->andThrow(new RuntimeException('delivery unavailable'));
        $user = User::factory()->create(['role' => 'admin']);
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertSessionHasErrors('email')->assertSessionMissing(InternalOtp::CHALLENGE);
        $this->assertGuest();
        $this->assertTrue(InternalOneTimePassword::query()->sole()->isExpired());
    }

    public function test_codes_are_required_for_internal_accounts_on_other_tenants_too(): void
    {
        $tenant = clone Tenant::current();
        $tenant->id = 8;
        $tenant->domain = 'another.test';

        $this->app->instance('currentTenant', $tenant);
        $user = User::factory()->create(['role' => 'superadmin']);
        $this->begin($user);
        $this->assertGuest();
        $this->post('/login/code', ['code' => $this->code($user)])->assertRedirect('/dashboard');
        $this->assertSame(8, session(WebSession::MARKER)['tenant']);
    }

    public function test_pending_otp_cannot_replay_an_internal_livewire_snapshot(): void
    {
        $user = User::factory()->create(['role' => 'superadmin']);
        $html = $this->actingAsWebUser($user)->get('/users')->assertOk()->getContent();
        preg_match('/wire:snapshot="([^"]+)"/', $html, $matches);
        $this->assertNotEmpty($matches);
        resolve(WebSession::class)->closeLocal(request());
        Auth::forgetGuards();
        $this->withCookie(session()->getName(), session()->getId());
        $this->begin($user);

        $this->postJson(Livewire::getUpdateUri(), [
            'components' => [['snapshot' => html_entity_decode($matches[1], ENT_QUOTES), 'updates' => ['search' => 'test'], 'calls' => []]],
        ], ['X-Livewire' => 'true'])->assertUnauthorized();
        $this->assertGuest();
    }

    public function test_code_submission_requires_csrf_when_real_middleware_is_enabled(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->begin($user);
        $this->app->instance('env', 'production');
        $this->post('/login/code', ['code' => $this->code($user)])->assertStatus(419);
        $this->assertGuest();
    }

    public static function roles(): array
    {
        return [['admin'], ['financial'], ['superadmin']];
    }

    public static function changes(): array
    {
        return array_map(fn (string $change): array => [$change], ['password', 'role', 'email', 'tenant', 'origin', 'session', 'logout']);
    }

    private function begin(User $user): void
    {
        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/login/code');
        $this->withCookie(session()->getName(), $response->getCookie(session()->getName())->getValue());
    }

    private function code(User $user): string
    {
        return Notification::sent($user, InternalLoginCode::class)->last()->code;
    }
}
