<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireCheckoutAccess
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $checkout = $request->route('checkout');
        $token = $request->input('t');
        abort_if($checkout->status === 'disabled', 404);
        abort_unless(is_string($token) && $token !== '' && hash_equals($checkout->token, $token), 404);

        return $next($request);
    }
}
