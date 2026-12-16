<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\WebSession;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureCurrentWebSession
{
    public function __construct(private WebSession $webSession) {}

    public function handle(Request $request, Closure $next): Response
    {
        Auth::shouldUse('web');
        $guard = Auth::guard('web');
        $id = $request->session()->get(Auth::getName());
        $hasMarker = $request->session()->has(WebSession::MARKER);

        if ($id === null && ! $hasMarker && ! Auth::hasUser()) {
            return $next($request);
        }

        if ($hasMarker && (is_int($id) || is_string($id))) {
            try {
                $user = User::query()->useWritePdo()->whereNotNull('auth_version')->find($id);
            } catch (QueryException $exception) {
                report($exception);
                $user = null;
            }

            if ($user !== null && $this->webSession->matches($request, $user)) {
                $guard->setUser($user);

                return $next($request);
            }
        }

        $this->webSession->closeLocal($request);

        if ($request->routeIs('login') && $request->isMethod('GET')) {
            return $next($request);
        }

        return $request->expectsJson() ? response()->json(['message' => __('Unauthenticated.')], 401) : to_route('login');
    }
}
