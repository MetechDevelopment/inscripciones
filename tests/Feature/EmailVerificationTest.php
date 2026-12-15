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
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_resends_are_limited_without_claiming_another_email_was_sent(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email_verified_at' => null, 'role' => 'admin']);
        $this->actingAsWebUser($user)->post('/email/verification-notification')->assertSessionHas('status', 'verification-link-sent');
        $this->post('/email/verification-notification')->assertSessionHasErrors('email');
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
    }

    public function test_api_budget_does_not_block_web_email_verification(): void
    {
        config(['mail_limits.mail_per_minute' => 1]);
        resolve(MailSafetyLimits::class)->reserveMail();
        $user = User::factory()->create(['email_verified_at' => null, 'role' => 'admin']);
        $this->actingAsWebUser($user)->post('/email/verification-notification')
            ->assertSessionHas('status', 'verification-link-sent')->assertSessionHasNoErrors();
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $this->assertCount(1, $transport->messages());
        $this->assertSame(1, MailSafetyCounter::query()->findOrFail('mail-hour')->hits);
    }

    public function test_verified_recipient_does_not_consume_a_verification_or_global_slot(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $user->sendEmailVerificationNotification();
        $this->assertSame(0, MailSafetyCounter::query()->count());
    }

    public function test_verification_storage_failure_does_not_send_email(): void
    {
        Schema::connection('landlord')->drop('mail_safety_counters');
        $user = User::factory()->create(['email_verified_at' => null, 'role' => 'admin']);
        $this->actingAsWebUser($user)->post('/email/verification-notification')->assertSessionHasErrors('email');
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $this->assertCount(0, $transport->messages());
    }

    public function test_email_verification_screen_can_be_rendered(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => null,
            'role' => 'admin',
        ]);

        $response = $this->actingAsWebUser($user)->get('/verify-email');

        $response->assertOk();
    }

    public function test_email_can_be_verified(): void
    {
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
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $response->assertRedirect(RouteServiceProvider::HOME.'?verified=1');
    }

    public function test_email_is_not_verified_with_invalid_hash(): void
    {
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

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }
}
