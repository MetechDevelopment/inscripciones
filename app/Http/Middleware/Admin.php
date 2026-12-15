<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class Admin
{
    public function handle(Request $request, Closure $next): mixed
    {
        if (! in_array(auth()->user()?->role, ['admin', 'financial', 'superadmin'], true)) {
            auth()->logout();

            return to_route('login');
        }

        return $next($request);
    }
}
