<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\MailSafetyCounter;
use App\Services\MailSafetyLimits;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

pest()->extend(TestCase::class);

test('minute budget is shared and blocking does not extend the window', function (): void {
    $this->freezeTime();
    $limits = resolve(MailSafetyLimits::class);
    for ($i = 0; $i < 20; $i++) {
        expect($limits->reserveMail())->toBeTrue();
    }
    expect((new MailSafetyLimits)->reserveMail())->toBeFalse()
        ->and(MailSafetyCounter::query()->findOrFail('mail-hour')->hits)->toBe(20);
    $this->travel(59)->seconds();
    expect($limits->reserveMail())->toBeFalse();
    $this->travel(1)->seconds();
    expect($limits->reserveMail())->toBeTrue()
        ->and(MailSafetyCounter::query()->findOrFail('mail-hour')->hits)->toBe(21);
});

test('hour budget blocks without partially consuming minute capacity', function (): void {
    $this->freezeTime();
    $limits = resolve(MailSafetyLimits::class);
    for ($minute = 0; $minute < 5; $minute++) {
        for ($i = 0; $i < 20; $i++) {
            expect($limits->reserveMail())->toBeTrue();
        }
        $this->travel(60)->seconds();
    }
    expect($limits->reserveMail())->toBeFalse()
        ->and(MailSafetyCounter::query()->findOrFail('mail-hour')->hits)->toBe(100);
    $this->travel(55)->minutes();
    expect($limits->reserveMail())->toBeTrue()
        ->and(MailSafetyCounter::query()->findOrFail('mail-hour')->hits)->toBe(1);
});

test('budget alerts are once per threshold and window', function (): void {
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
});

test('hour alerts are once per threshold even after more blocked attempts', function (): void {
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
});

test('mail storage failure blocks without throwing into business operation', function (): void {
    Schema::connection('landlord')->drop('mail_safety_counters');
    expect(resolve(MailSafetyLimits::class)->reserveMail())->toBeFalse();
});

test('verification limits normalize recipients and enforce both windows', function (): void {
    $this->freezeTime();
    $limits = resolve(MailSafetyLimits::class);
    for ($i = 0; $i < 5; $i++) {
        expect($limits->verificationRetryAfter('test@example.test', '192.0.2.1'))->toBe(0)
            ->and($limits->verificationRetryAfter('TEST@example.test', '192.0.2.2'))->toBeGreaterThan(0);
        $this->travel(60)->seconds();
    }
    expect($limits->verificationRetryAfter('test@example.test', '192.0.2.3'))->toBeGreaterThan(0);
    $this->travel(10)->minutes();
    expect($limits->verificationRetryAfter('test@example.test', '192.0.2.1'))->toBe(0);
});

test('verification ip budget is shared between recipients', function (): void {
    $this->freezeTime();
    $limits = resolve(MailSafetyLimits::class);
    for ($i = 0; $i < 10; $i++) {
        expect($limits->verificationRetryAfter("test{$i}@example.test", '192.0.2.1'))->toBe(0);
    }
    expect($limits->verificationRetryAfter('new@example.test', '192.0.2.1'))->toBe(900)
        ->and($limits->verificationRetryAfter('new@example.test', '192.0.2.2'))->toBe(0);
    $this->travel(899)->seconds();
    expect($limits->verificationRetryAfter('new@example.test', '192.0.2.1'))->toBe(1);
    $this->travel(1)->seconds();
    expect($limits->verificationRetryAfter('new@example.test', '192.0.2.1'))->toBe(0);
});
