<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\MailSafetyCounter;
use Illuminate\Support\Facades\Log;
use Throwable;

class MailSafetyLimits
{
    public function registrationRetryAfter(string $ip): int
    {
        return (new MailSafetyCounter)->getConnection()->transaction(function () use ($ip): int {
            $counter = $this->counter('registration:'.hash('sha256', $ip), 60);

            if ($counter->blocked_until?->isFuture()) {
                return max(1, (int) ceil(now()->diffInSeconds($counter->blocked_until)));
            }

            if ($counter->hits >= config('mail_limits.registration_per_minute')) {
                $counter->blocked_until = now()->addSeconds(config('mail_limits.registration_ban_seconds'));
                $counter->expires_at = $counter->blocked_until;
                $counter->save();
                Log::warning('Registration request blocked.', ['reason' => 'ip_banned']);

                return (int) config('mail_limits.registration_ban_seconds');
            }

            $counter->hits++;
            $counter->save();

            return 0;
        }, 3);
    }

    public function verificationRetryAfter(string $email, string $ip): int
    {
        $recipient = hash('sha256', strtolower(trim($email)));

        return $this->reserve([
            'verification-recipient-minute:'.$recipient => [(int) config('mail_limits.verification_per_minute'), 60],
            'verification-recipient-quarter:'.$recipient => [(int) config('mail_limits.verification_per_quarter_hour'), 900],
            'verification-ip:'.hash('sha256', $ip) => [(int) config('mail_limits.verification_ip_per_quarter_hour'), 900],
        ]);
    }

    public function reserveMail(): bool
    {
        try {
            $retryAfter = $this->reserve([
                'mail-minute' => [(int) config('mail_limits.mail_per_minute'), 60],
                'mail-hour' => [(int) config('mail_limits.mail_per_hour'), 3600],
            ], true);
        } catch (Throwable $throwable) {
            Log::error('Mail blocked.', ['reason' => 'limit_storage_unavailable', 'exception' => $throwable::class]);

            return false;
        }

        if ($retryAfter > 0) {
            Log::notice('Mail blocked.', ['reason' => 'global_limit']);

            return false;
        }

        return true;
    }

    /** @param array<string, array{int, int}> $windows */
    private function reserve(array $windows, bool $alert = false): int
    {
        ksort($windows);
        $alerts = [];
        $retryAfter = (new MailSafetyCounter)->getConnection()->transaction(function () use ($windows, $alert, &$alerts): int {
            $alerts = [];
            $counters = [];
            $wait = 0;

            foreach ($windows as $key => [$limit, $seconds]) {
                $counter = $this->counter($key, $seconds);
                $counters[$key] = $counter;

                if ($counter->hits >= $limit) {
                    $wait = max($wait, (int) ceil(now()->diffInSeconds($counter->expires_at)));
                }
            }

            if ($wait > 0) {
                return $wait;
            }

            foreach ($windows as $key => [$limit]) {
                $counter = $counters[$key];
                $counter->hits++;

                if ($alert) {
                    $level = $counter->hits >= $limit ? 2 : ($counter->hits >= (int) ceil($limit * 0.8) ? 1 : 0);

                    if ($level > $counter->alert_level) {
                        $counter->alert_level = $level;
                        $alerts[] = ['window' => $key, 'level' => $level === 2 ? 'limit_reached' : 'warning', 'attempts' => $counter->hits, 'limit' => $limit];
                    }
                }

                $counter->save();
            }

            return 0;
        }, 3);

        foreach ($alerts as $context) {
            Log::warning('Mail budget threshold reached.', $context);
        }

        return $retryAfter;
    }

    private function counter(string $key, int $seconds): MailSafetyCounter
    {
        MailSafetyCounter::query()->createOrFirst(['key' => $key], ['expires_at' => now()->addSeconds($seconds)]);
        $counter = MailSafetyCounter::query()->whereKey($key)->lockForUpdate()->firstOrFail();

        if ($counter->expires_at->lessThanOrEqualTo(now())) {
            $counter->fill(['hits' => 0, 'expires_at' => now()->addSeconds($seconds), 'blocked_until' => null, 'alert_level' => 0]);
        }

        return $counter;
    }
}
