<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\TransientToken;

class Authenticate extends Middleware
{
    /** @param array<array-key, mixed> $guards */
    protected function authenticate($request = null, array $guards = []): void
    {
        parent::authenticate($request, $guards);

        $user = $request->user();

        if ($user->role === 'customer'
            || ($user->role === 'staff' && (Auth::getDefaultDriver() === 'web'
                || $user->currentAccessToken() instanceof TransientToken))) {
            if ($request->hasSession()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            $this->unauthenticated($request, $guards);
        }
    }

    protected function redirectTo(Request $request): ?string
    {
        if (! $request->expectsJson()) {
            return route('login');
        }

        return null;
    }
}
