<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\InternalOneTimePassword;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\OneTimePasswords\Actions\CreateOneTimePasswordAction;
use TypeError;

class CreateInternalOneTimePassword extends CreateOneTimePasswordAction
{
    public function execute(Authenticatable $user, ?int $expiresInMinutes = null, ?Request $request = null): InternalOneTimePassword
    {
        throw_unless($user instanceof User, TypeError::class, 'Internal one-time passwords require an application user.');

        $request ??= request();

        return $user->getConnection()->transaction(function () use ($user, $request): InternalOneTimePassword {
            $user = User::query()->whereKey($user->getAuthIdentifier())->lockForUpdate()->firstOrFail();
            $sent = InternalOneTimePassword::query()->where('authenticatable_type', User::class)
                ->where('authenticatable_id', $user->getKey())->where('last_sent_at', '>', now()->subMinutes(15));

            if ((int) (clone $sent)->sum('sends') >= 5
                || (clone $sent)->where('last_sent_at', '>', now()->subMinute())->exists()) {
                throw ValidationException::withMessages(['code' => 'Espera antes de solicitar otro código.']);
            }

            $otp = InternalOneTimePassword::query()->where('challenge', $request->session()->get(InternalOtp::CHALLENGE))
                ->where('authenticatable_type', User::class)->where('authenticatable_id', $user->getKey())
                ->lockForUpdate()->first();
            $context = InternalOneTimePassword::context($request, $user);

            if ($otp !== null && ($otp->origin_properties !== $context || $otp->attempts >= 5 || $otp->created_at->lt(now()->subMinutes(15)))) {
                throw ValidationException::withMessages(['code' => 'Inicia sesión de nuevo para solicitar un código.']);
            }

            if ($otp === null) {
                InternalOneTimePassword::query()->where('authenticatable_type', User::class)
                    ->where('authenticatable_id', $user->getKey())->update(['expires_at' => now()]);
                $otp = new InternalOneTimePassword([
                    'challenge' => Str::random(64),
                    'authenticatable_type' => User::class,
                    'authenticatable_id' => $user->getKey(),
                    'origin_properties' => $context,
                    'attempts' => 0,
                    'sends' => 0,
                ]);
            }

            do {
                $plainText = $this->passwordGenerator->generate();
            } while ($otp->exists && Hash::check($plainText, $otp->password));
            $otp->fill([
                'password' => Hash::make($plainText),
                'expires_at' => now()->addMinutes(2),
                'last_sent_at' => now(),
                'sends' => $otp->sends + 1,
            ])->save();
            $otp->plainTextPassword = $plainText;

            return $otp;
        });
    }
}
