<?php

namespace App\Http\Middleware;

use Closure;
use Spatie\Multitenancy\Http\Middleware\NeedsTenant;
use Symfony\Component\HttpFoundation\Response;

class NeedsTenantWhenEnabled extends NeedsTenant
{
    public function handle(mixed $request, Closure $next): Response
    {
        if (config('multitenancy.switch_tenant_tasks', []) === []) {
            return $next($request);
        }

        return parent::handle($request, $next);
    }
}
