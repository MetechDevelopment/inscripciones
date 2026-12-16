<?php

namespace Tests\Feature;

use App\Models\MailSafetyCounter;
use App\Models\User;
use App\Providers\RouteServiceProvider;
use App\Services\MailSafetyLimits;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Assert;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

test('resends are limited without claiming another email was sent', function (): void {
    Notification::fake();
    $user = User::factory()->create(['email_verified_at' => null, 'role' => 'admin']);
    $this->actingAsWebUser($user)->post('/email/verification-notification')->assertSessionHas('status', 'verification-link-sent');
    $this->post('/email/verification-notification')->assertSessionHasErrors('email');
    Notification::assertSentToTimes($user, VerifyEmail::class, 1);
});

test('api budget does not block web email verification', function (): void {
    config(['mail_limits.mail_per_minute' => 1]);
    resolve(MailSafetyLimits::class)->reserveMail();
    $user = User::factory()->create(['email_verified_at' => null, 'role' => 'admin']);
    $this->actingAsWebUser($user)->post('/email/verification-notification')
        ->assertSessionHas('status', 'verification-link-sent')->assertSessionHasNoErrors();
    $transport = Mail::mailer('array')->getSymfonyTransport();
    Assert::assertInstanceOf(ArrayTransport::class, $transport);
    expect($transport->messages())->toHaveCount(1)
        ->and(MailSafetyCounter::query()->findOrFail('mail-hour')->hits)->toBe(1);
});

test('verified recipient does not consume a verification or global slot', function (): void {
    $user = User::factory()->create(['role' => 'admin']);
    $user->sendEmailVerificationNotification();

    expect(MailSafetyCounter::query()->count())->toBe(0);
});

test('verification storage failure does not send email', function (): void {
    Schema::connection('landlord')->drop('mail_safety_counters');
    $user = User::factory()->create(['email_verified_at' => null, 'role' => 'admin']);
    $this->actingAsWebUser($user)->post('/email/verification-notification')->assertSessionHasErrors('email');
    $transport = Mail::mailer('array')->getSymfonyTransport();
    Assert::assertInstanceOf(ArrayTransport::class, $transport);
    expect($transport->messages())->toBeEmpty();
});

test('email verification screen can be rendered', function (): void {
    $user = User::factory()->create([
        'email_verified_at' => null,
        'role' => 'admin',
    ]);

    $response = $this->actingAsWebUser($user)->get('/verify-email');

    $response->assertOk();
});

test('email can be verified', function (): void {
    Event::fake();

    $user = User::factory()->create([
        'email_verified_at' => null,
        'role' => 'admin',
    ]);

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1($user->email)]
    );

    $response = $this->actingAsWebUser($user)->get($verificationUrl);

    Event::assertDispatched(Verified::class);
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    $response->assertRedirect(RouteServiceProvider::HOME.'?verified=1');
});

test('email is not verified with invalid hash', function (): void {
    $user = User::factory()->create([
        'email_verified_at' => null,
        'role' => 'admin',
    ]);

    $verificationUrl = URL::temporarySignedRoute(
        'verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1('wrong-email')]
    );

    $this->actingAsWebUser($user)->get($verificationUrl);

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});
