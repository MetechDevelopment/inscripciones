<?php

declare(strict_types=1);

namespace App\Services;

use App\Http\Requests\Auth\LoginRequest;
use App\Models\InternalOneTimePassword;
use App\Models\User;
use App\Notifications\InternalLoginCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Spatie\OneTimePasswords\Support\Config;
use Throwable;

class InternalOtp
{
    public const string CHALLENGE = 'auth.otp_challenge';

    public function __construct(private WebSession $webSession) {}

    public function start(LoginRequest $request): void
    {
        $this->limitDelivery($request);
        $otp = (new User)->getConnection()->transaction(function () use ($request): InternalOneTimePassword {
            $user = $request->authenticate();

            if (Hash::needsRehash($user->password)) {
                $user->forceFill(['password' => Hash::make($request->input('password'))])->save();
                $user->refresh();
            }

            $request->session()->forget(self::CHALLENGE);
            $request->session()->regenerate(true);

            return Config::getAction('create_one_time_password', CreateInternalOneTimePassword::class)->execute($user, request: $request);
        });

        $request->session()->put(self::CHALLENGE, $otp->challenge);
        $this->deliver($request, $otp);
    }

    public function pending(Request $request): ?InternalOneTimePassword
    {
        $challenge = $request->session()->get(self::CHALLENGE);

        if (! is_string($challenge)) {
            return null;
        }

        $otp = InternalOneTimePassword::query()->where('challenge', $challenge)->first();
        if ($otp === null) {
            return null;
        }

        $user = User::query()->find($otp->authenticatable_id);

        if ($user === null || ! in_array($user->role, ['admin', 'financial', 'superadmin'], true)
            || $otp->created_at->lt(now()->subMinutes(15))
            || $otp->origin_properties !== InternalOneTimePassword::context($request, $user)) {
            return null;
        }

        return $otp;
    }

    public function verify(Request $request, string $code): bool
    {
        $otp = $this->pending($request);

        if (! $otp instanceof InternalOneTimePassword) {
            return false;
        }

        $user = (new User)->getConnection()->transaction(function () use ($otp, $code, $request): ?User {
            $user = User::query()->whereKey($otp->authenticatable_id)->lockForUpdate()->first();

            if ($user === null) {
                return null;
            }

            $result = Config::getAction('consume_one_time_password', ConsumeInternalOneTimePassword::class)
                ->execute($user, $code, $request);

            return $result->isOk() ? $user : null;
        });

        if ($user === null) {
            return false;
        }

        $request->session()->forget(self::CHALLENGE);
        Auth::guard('web')->login($user);
        $request->session()->regenerateToken();
        $this->webSession->stamp($request, $user);

        return true;
    }

    public function resend(Request $request): void
    {
        $this->limitDelivery($request);
        $otp = $this->pending($request);

        if (! $otp instanceof InternalOneTimePassword) {
            throw ValidationException::withMessages(['code' => 'Inicia sesión de nuevo para solicitar un código.']);
        }

        $otp = Config::getAction('create_one_time_password', CreateInternalOneTimePassword::class)
            ->execute(User::query()->findOrFail($otp->authenticatable_id), request: $request);
        $this->deliver($request, $otp);
    }

    private function limitDelivery(Request $request): void
    {
        $key = 'otp-delivery-ip:'.hash('sha256', (string) $request->ip());

        if (RateLimiter::tooManyAttempts($key, 30)) {
            throw ValidationException::withMessages(['code' => 'Espera antes de solicitar otro código.']);
        }

        RateLimiter::hit($key, 900);
    }

    private function deliver(Request $request, InternalOneTimePassword $otp): void
    {
        try {
            $user = User::query()->findOrFail($otp->authenticatable_id);

            if (resolve(MailSafetyLimits::class)->verificationRetryAfter($user->email, (string) $request->ip()) > 0) {
                Log::notice('Internal login code blocked.', ['reason' => 'recipient_or_ip_limit']);

                throw ValidationException::withMessages(['email' => 'Espera antes de solicitar otro código.']);
            }

            $user->notifyNow(new InternalLoginCode($otp->plainTextPassword));
        } catch (Throwable $throwable) {
            $otp->update(['expires_at' => now()]);
            $request->session()->forget(self::CHALLENGE);
            Log::warning('Internal login code delivery failed.', ['exception' => $throwable::class]);

            throw ValidationException::withMessages(['email' => 'No se ha podido enviar el código. Inténtalo más tarde.']);
        } finally {
            $otp->plainTextPassword = null;
        }
    }
}
