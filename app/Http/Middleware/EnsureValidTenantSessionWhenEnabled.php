<?php

namespace App\Http\Middleware;

use Closure;
use Spatie\Multitenancy\Http\Middleware\EnsureValidTenantSession;

class EnsureValidTenantSessionWhenEnabled extends EnsureValidTenantSession
{
    public function handle($request, Closure $next)
    {
        if (empty(config('multitenancy.switch_tenant_tasks'))) {
            return $next($request);
        }

        return parent::handle($request, $next);
    }
}
