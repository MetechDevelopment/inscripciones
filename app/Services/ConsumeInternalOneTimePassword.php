<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\InternalOneTimePassword;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Spatie\OneTimePasswords\Actions\ConsumeOneTimePasswordAction;
use Spatie\OneTimePasswords\Enums\ConsumeOneTimePasswordResult as Result;
use TypeError;

class ConsumeInternalOneTimePassword extends ConsumeOneTimePasswordAction
{
    public function execute(Authenticatable $user, string $password, Request $request): Result
    {
        throw_unless($user instanceof User, TypeError::class, 'Internal one-time passwords require an application user.');

        return $user->getConnection()->transaction(function () use ($user, $password, $request): Result {
            $user = User::query()->whereKey($user->getAuthIdentifier())->lockForUpdate()->firstOrFail();
            $otp = InternalOneTimePassword::query()->where('challenge', $request->session()->get(InternalOtp::CHALLENGE))
                ->where('authenticatable_type', User::class)->where('authenticatable_id', $user->getKey())
                ->lockForUpdate()->first();

            if ($otp === null || ! in_array($user->role, ['admin', 'financial', 'superadmin'], true)) {
                return Result::NoOneTimePasswordsFound;
            }

            if ($otp->origin_properties !== InternalOneTimePassword::context($request, $user)) {
                return Result::DifferentOrigin;
            }

            if ($otp->isExpired()) {
                return Result::OneTimePasswordExpired;
            }

            if ($otp->attempts >= 5) {
                return Result::RateLimitExceeded;
            }

            $otp->increment('attempts');

            if (! Hash::check($password, $otp->password)) {
                return Result::IncorrectOneTimePassword;
            }

            $this->onSuccessfullyValidated($user, $otp);

            return Result::Ok;
        });
    }
}
