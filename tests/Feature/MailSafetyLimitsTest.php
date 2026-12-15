<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\MailSafetyCounter;
use App\Services\MailSafetyLimits;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MailSafetyLimitsTest extends TestCase
{
    public function test_minute_budget_is_shared_and_blocking_does_not_extend_the_window(): void
    {
        $this->freezeTime();
        $limits = resolve(MailSafetyLimits::class);
        for ($i = 0; $i < 20; $i++) {
            $this->assertTrue($limits->reserveMail());
        }
        $this->assertFalse((new MailSafetyLimits)->reserveMail());
        $this->assertSame(20, MailSafetyCounter::query()->findOrFail('mail-hour')->hits);
        $this->travel(59)->seconds();
        $this->assertFalse($limits->reserveMail());
        $this->travel(1)->seconds();
        $this->assertTrue($limits->reserveMail());
        $this->assertSame(21, MailSafetyCounter::query()->findOrFail('mail-hour')->hits);
    }

    public function test_hour_budget_blocks_without_partially_consuming_minute_capacity(): void
    {
        $this->freezeTime();
        $limits = resolve(MailSafetyLimits::class);
        for ($minute = 0; $minute < 5; $minute++) {
            for ($i = 0; $i < 20; $i++) {
                $this->assertTrue($limits->reserveMail());
            }
            $this->travel(60)->seconds();
        }
        $this->assertFalse($limits->reserveMail());
        $this->assertSame(100, MailSafetyCounter::query()->findOrFail('mail-hour')->hits);
        $this->travel(55)->minutes();
        $this->assertTrue($limits->reserveMail());
        $this->assertSame(1, MailSafetyCounter::query()->findOrFail('mail-hour')->hits);
    }

    public function test_budget_alerts_are_once_per_threshold_and_window(): void
    {
        $log = Log::spy();
        $limits = resolve(MailSafetyLimits::class);
        for ($i = 0; $i < 20; $i++) {
            $limits->reserveMail();
        }
        $limits->reserveMail();
        $limits->reserveMail();
        $log->shouldHaveReceived('warning')->with('Mail budget threshold reached.', [
            'window' => 'mail-minute', 'level' => 'warning', 'attempts' => 16, 'limit' => 20,
        ])->once();
        $log->shouldHaveReceived('warning')->with('Mail budget threshold reached.', [
            'window' => 'mail-minute', 'level' => 'limit_reached', 'attempts' => 20, 'limit' => 20,
        ])->once();
    }

    public function test_hour_alerts_are_once_per_threshold_even_after_more_blocked_attempts(): void
    {
        $this->freezeTime();
        $log = Log::spy();
        $limits = resolve(MailSafetyLimits::class);
        for ($minute = 0; $minute < 5; $minute++) {
            for ($i = 0; $i < 20; $i++) {
                $limits->reserveMail();
            }
            $this->travel(60)->seconds();
        }
        $limits->reserveMail();
        $limits->reserveMail();
        $log->shouldHaveReceived('warning')->with('Mail budget threshold reached.', [
            'window' => 'mail-hour', 'level' => 'warning', 'attempts' => 80, 'limit' => 100,
        ])->once();
        $log->shouldHaveReceived('warning')->with('Mail budget threshold reached.', [
            'window' => 'mail-hour', 'level' => 'limit_reached', 'attempts' => 100, 'limit' => 100,
        ])->once();
    }

    public function test_mail_storage_failure_blocks_without_throwing_into_business_operation(): void
    {
        Schema::connection('landlord')->drop('mail_safety_counters');
        $this->assertFalse(resolve(MailSafetyLimits::class)->reserveMail());
    }

    public function test_verification_limits_normalize_recipients_and_enforce_both_windows(): void
    {
        $this->freezeTime();
        $limits = resolve(MailSafetyLimits::class);
        for ($i = 0; $i < 5; $i++) {
            $this->assertSame(0, $limits->verificationRetryAfter('test@example.test', '192.0.2.1'));
            $this->assertGreaterThan(0, $limits->verificationRetryAfter('TEST@example.test', '192.0.2.2'));
            $this->travel(60)->seconds();
        }
        $this->assertGreaterThan(0, $limits->verificationRetryAfter('test@example.test', '192.0.2.3'));
        $this->travel(10)->minutes();
        $this->assertSame(0, $limits->verificationRetryAfter('test@example.test', '192.0.2.1'));
    }

    public function test_verification_ip_budget_is_shared_between_recipients(): void
    {
        $this->freezeTime();
        $limits = resolve(MailSafetyLimits::class);
        for ($i = 0; $i < 10; $i++) {
            $this->assertSame(0, $limits->verificationRetryAfter("test{$i}@example.test", '192.0.2.1'));
        }
        $this->assertSame(900, $limits->verificationRetryAfter('new@example.test', '192.0.2.1'));
        $this->assertSame(0, $limits->verificationRetryAfter('new@example.test', '192.0.2.2'));
        $this->travel(899)->seconds();
        $this->assertSame(1, $limits->verificationRetryAfter('new@example.test', '192.0.2.1'));
        $this->travel(1)->seconds();
        $this->assertSame(0, $limits->verificationRetryAfter('new@example.test', '192.0.2.1'));
    }
}
