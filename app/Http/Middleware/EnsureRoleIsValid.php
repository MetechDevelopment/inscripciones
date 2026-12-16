<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRoleIsValid
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! in_array($request->user()->role, ['admin', 'superadmin', 'staff'], true)) {
            return abort(401, 'Unauthorized Mother fucker');
        }

        return $next($request);
    }
}
