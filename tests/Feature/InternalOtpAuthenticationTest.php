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
use PHPUnit\Framework\Assert;
use RuntimeException;
use Spatie\Multitenancy\Models\Tenant;
use Tests\TestCase;

abstract class InternalOtpAuthenticationTest extends TestCase
{
    use DatabaseTransactions;

    protected function begin(User $user): void
    {
        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/login/code');
        $this->withCookie(session()->getName(), $response->getCookie(session()->getName())->getValue());
    }

    protected function code(User $user): string
    {
        return Notification::sent($user, InternalLoginCode::class)->last()->code;
    }
}

pest()->extend(InternalOtpAuthenticationTest::class);

beforeEach(function (): void {

    Notification::fake();
});

test('password only creates a challenge and never authenticates', function (string $role): void {
    $user = User::factory()->create(['role' => $role]);
    $this->begin($user);
    $this->assertGuest();
    expect(session(WebSession::MARKER))->toBeNull();
    $this->get('/account/password')->assertRedirect('/login');
    $this->assertGuest();
    expect($user->tokens()->count())->toBe(0);
    Notification::assertSentTo($user, InternalLoginCode::class);
})->with('roles');

test('valid code authenticates once and rotates session and csrf', function (): void {
    $user = User::factory()->create(['role' => 'admin']);
    $this->begin($user);
    $id = session()->getId();
    $csrf = session()->token();
    $code = $this->code($user);
    $otp = InternalOneTimePassword::query()->sole();
    expect($otp->password)->not->toBe($code)
        ->and(Hash::check($code, $otp->password))->toBeTrue()
        ->and($otp->toArray())->not->toHaveKey('password');
    $this->get('/login/code')->assertOk()->assertSeeHtml('autocomplete="one-time-code"')
        ->assertSeeText('Revisa tu correo')
        ->assertSeeText('Paso 2 de 2')
        ->assertSeeText('Verificar y entrar')
        ->assertSeeHtml('aria-describedby="code-hint"')
        ->assertHeader('Cache-Control', 'no-store, private');

    $this->post('/login/code', ['code' => $code])->assertRedirect('/dashboard')
        ->assertSessionMissing(InternalOtp::CHALLENGE);
    $this->assertAuthenticatedAs($user);
    expect(session()->getId())->not->toBe($id)
        ->and(session()->token())->not->toBe($csrf)
        ->and(InternalOneTimePassword::query()->count())->toBe(0);
    $this->get('/account/password')->assertOk();
    Auth::forgetGuards();
    session()->invalidate();
    $this->withCookie(session()->getName(), session()->getId());
    $this->post('/login/code', ['code' => $code])->assertSessionHasErrors('code');
    $this->assertGuest();
});

test('code without a password challenge cannot log in', function (): void {
    $this->get('/login/code')->assertRedirect('/login');
    $this->post('/login/code', ['code' => '123456'])->assertSessionHasErrors('code')
        ->assertSessionMissing('_old_input.code');
    $this->assertGuest();
    Notification::assertNothingSent();
});

test('invalid password and customer or staff do not send codes', function (): void {
    foreach (['customer', 'staff', 'admin'] as $role) {
        $user = User::factory()->create(['role' => $role]);
        $this->post('/login', ['email' => $user->email, 'password' => $role === 'admin' ? 'wrong' : 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    Notification::assertNothingSent();
    expect(InternalOneTimePassword::query()->count())->toBe(0);
});

test('incorrect codes are counted and five attempts lock the challenge', function (): void {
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
    expect(InternalOneTimePassword::query()->sole()->attempts)->toBe(5);
    $this->post('/login/code', ['code' => $code])->assertSessionHasErrors('code');
    $this->travel(61)->seconds();
    $this->post('/login/code/resend')->assertSessionHasErrors('code');
    $this->assertGuest();
});

test('resend invalidates the previous code without resetting attempts', function (): void {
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
    expect(InternalOneTimePassword::query()->sole()->attempts)->toBe(1)
        ->and(InternalOneTimePassword::query()->sole()->sends)->toBe(2)
        ->and($newCode)->not->toBe($oldCode);
    $this->post('/login/code', ['code' => $oldCode])->assertSessionHasErrors('code');

    $this->post('/login/code', ['code' => $newCode])->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user);
});

test('expired code is rejected but can be resent within the challenge window', function (): void {
    $user = User::factory()->create(['role' => 'admin']);
    $this->begin($user);
    $code = $this->code($user);
    $this->travel(121)->seconds();
    $this->post('/login/code', ['code' => $code])->assertSessionHasErrors('code');
    $this->assertGuest();
    $this->post('/login/code/resend')->assertRedirect('/login/code');
    $this->post('/login/code', ['code' => $this->code($user)])->assertRedirect('/dashboard');
});

test('challenge cannot survive identity origin or session changes', function (string $change): void {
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
    expect(session(WebSession::MARKER))->toBeNull();
})->with('changes');

test('another accounts code cannot complete the pending login', function (): void {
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
});

test('ip delivery limit prevents issuing another challenge', function (): void {
    $user = User::factory()->create(['role' => 'admin']);
    $key = 'otp-delivery-ip:'.hash('sha256', '127.0.0.1');

    for ($i = 0; $i < 30; $i++) {
        RateLimiter::hit($key, 900);
    }

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('code');
    $this->assertGuest();
    Notification::assertNothingSent();
});

test('challenge expires after fifteen minutes even if a code was resent', function (): void {
    $user = User::factory()->create(['role' => 'admin']);
    $this->begin($user);
    $this->travel(14)->minutes();
    $this->post('/login/code/resend')->assertRedirect('/login/code');
    $this->travel(61)->seconds();
    $this->post('/login/code', ['code' => $this->code($user)])->assertSessionHasErrors('code');
    $this->post('/login/code/resend')->assertSessionHasErrors('code');
    $this->assertGuest();
});

test('resend and new password requests share the delivery limit', function (): void {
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
});

test('successful login does not reset the recipient mail cooldown', function (): void {
    $user = User::factory()->create(['role' => 'admin']);
    $this->begin($user);
    $this->post('/login/code', ['code' => $this->code($user)])->assertRedirect('/dashboard');
    $this->post('/logout')->assertRedirect('/');
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
    $this->assertGuest();
    $this->travel(61)->seconds();
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/login/code');
});

test('api budget does not block internal login codes', function (): void {
    Notification::swap(new ChannelManager($this->app));
    config(['mail_limits.mail_per_minute' => 1]);
    resolve(MailSafetyLimits::class)->reserveMail();
    $user = User::factory()->create(['role' => 'admin']);
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect('/login/code')->assertSessionHas(InternalOtp::CHALLENGE)->assertSessionHasNoErrors();
    $this->assertGuest();
    expect(InternalOneTimePassword::query()->sole()->isExpired())->toBeFalse();
    $transport = Mail::mailer('array')->getSymfonyTransport();
    Assert::assertInstanceOf(ArrayTransport::class, $transport);
    expect($transport->messages())->toHaveCount(1)
        ->and(MailSafetyCounter::query()->findOrFail('mail-hour')->hits)->toBe(1);
});

test('global storage failure blocks otp and invalidates the pending challenge', function (): void {
    Notification::swap(new ChannelManager($this->app));
    Schema::connection('landlord')->drop('mail_safety_counters');
    $user = User::factory()->create(['role' => 'admin']);
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors('email')->assertSessionMissing(InternalOtp::CHALLENGE);
    $this->assertGuest();
    expect(InternalOneTimePassword::query()->sole()->isExpired())->toBeTrue();
});

test('mail failure does not authenticate and invalidates the pending challenge', function (): void {
    Notification::shouldReceive('sendNow')->once()->andThrow(new RuntimeException('delivery unavailable'));
    $user = User::factory()->create(['role' => 'admin']);
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors('email')->assertSessionMissing(InternalOtp::CHALLENGE);
    $this->assertGuest();
    expect(InternalOneTimePassword::query()->sole()->isExpired())->toBeTrue();
});

test('codes are required for internal accounts on other tenants too', function (): void {
    $tenant = clone Tenant::current();
    $tenant->id = 8;
    $tenant->domain = 'another.test';

    $this->app->instance('currentTenant', $tenant);
    $user = User::factory()->create(['role' => 'superadmin']);
    $this->begin($user);
    $this->assertGuest();
    $this->post('/login/code', ['code' => $this->code($user)])->assertRedirect('/dashboard');
    expect(session(WebSession::MARKER)['tenant'])->toBe(8);
});

test('pending otp cannot replay an internal livewire snapshot', function (): void {
    $user = User::factory()->create(['role' => 'superadmin']);
    $html = $this->actingAsWebUser($user)->get('/users')->assertOk()->getContent();
    Assert::assertIsString($html);
    preg_match('/wire:snapshot="([^"]+)"/', $html, $matches);
    $snapshot = $matches[1] ?? null;
    Assert::assertIsString($snapshot);
    resolve(WebSession::class)->closeLocal(request());
    Auth::forgetGuards();
    $this->withCookie(session()->getName(), session()->getId());
    $this->begin($user);

    $this->postJson(Livewire::getUpdateUri(), [
        'components' => [['snapshot' => html_entity_decode($snapshot, ENT_QUOTES), 'updates' => ['search' => 'test'], 'calls' => []]],
    ], ['X-Livewire' => 'true'])->assertUnauthorized();
    $this->assertGuest();
});

test('code submission requires csrf when real middleware is enabled', function (): void {
    $user = User::factory()->create(['role' => 'admin']);
    $this->begin($user);
    $this->app->instance('env', 'production');
    $this->post('/login/code', ['code' => $this->code($user)])->assertStatus(419);
    $this->assertGuest();
});

dataset('roles', function (): array {
    return [['admin'], ['financial'], ['superadmin']];
});

dataset('changes', function (): array {
    return array_map(fn (string $change): array => [$change], ['password', 'role', 'email', 'tenant', 'origin', 'session', 'logout']);
});
