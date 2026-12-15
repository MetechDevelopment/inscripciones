<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

class ForgetRememberCookie
{
    public function handle(Request $request, Closure $next): Response
    {
        Auth::shouldUse('web');
        $name = Auth::getRecallerName();

        if ($request->cookies->has($name)) {
            Cookie::queue(Cookie::forget($name, config('session.path'), config('session.domain')));
        }

        return $next($request);
    }
}
