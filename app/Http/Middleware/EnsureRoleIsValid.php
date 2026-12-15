<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class EnsureRoleIsValid
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response|RedirectResponse)  $next
     * @return Response|RedirectResponse
     */
    public function handle(Request $request, Closure $next)
    {
        if (! in_array($request->user()->role, ['admin', 'superadmin', 'staff'], true)) {
            return abort(401, 'Unauthorized Mother fucker');
        }

        return $next($request);
    }
}
