<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Log\Context\Repository;
use Symfony\Component\HttpFoundation\Response;

class SetApiMailContext
{
    public function __construct(private Repository $context) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        return $this->context->scope(fn (): Response => $next($request), hidden: ['api_mail' => true]);
    }
}
