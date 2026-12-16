<?php

namespace App\Http\Middleware;

use App\Models\Partner;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class GetDomain
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $host = str_replace('.test', '', request()->getHost());
        $hostNames = explode('.', $host);
        $domain = $hostNames[count($hostNames) - 2];
        $partner = Partner::query()->where('slug', $domain)->first();

        View::share('domain', $domain);
        View::share('partner', $partner);
        $request->attributes->set('current_partner', $partner);

        return $next($request);
    }
}
