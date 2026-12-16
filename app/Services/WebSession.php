<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Spatie\Multitenancy\Models\Tenant;

class WebSession
{
    public const string MARKER = 'auth.web_session';

    public function stamp(Request $request, User $user): void
    {
        $request->session()->put(self::MARKER, $this->marker($user));
    }

    public function matches(Request $request, User $user): bool
    {
        return $request->session()->get(self::MARKER) === $this->marker($user);
    }

    public function revoke(User $user): void
    {
        $user->newQuery()->whereKey($user->getKey())->increment('auth_version');
    }

    public function logout(Request $request): void
    {
        $guard = Auth::guard('web');

        try {
            $user = $guard->user();
            if ($user !== null) {
                $this->revoke($user);
            }

            $guard->logout();
        } finally {
            $this->closeLocal($request);
        }
    }

    public function closeLocal(Request $request): void
    {
        Auth::shouldUse('web');
        Auth::forgetUser();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    /** @return array{tenant: int|string|null, user: int|string, version: int} */
    private function marker(User $user): array
    {
        return [
            'tenant' => Tenant::current()?->getKey(),
            'user' => $user->getKey(),
            'version' => $user->auth_version,
        ];
    }
}
