<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\MailSafetyLimits;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class LimitRegistrationRequests
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $retryAfter = resolve(MailSafetyLimits::class)->registrationRetryAfter((string) $request->ip());
        } catch (Throwable $throwable) {
            Log::error('Registration request blocked.', ['reason' => 'limit_storage_unavailable', 'exception' => $throwable::class]);

            return response()->json('KO', 503);
        }

        if ($retryAfter > 0) {
            return response()->json('KO', 429, ['Retry-After' => (string) $retryAfter]);
        }

        return $next($request);
    }
}
