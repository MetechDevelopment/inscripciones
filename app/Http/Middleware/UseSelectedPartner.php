<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Partner;
use App\Models\User;
use App\Services\PartnerAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class UseSelectedPartner
{
    public function __construct(private PartnerAccess $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('web');
        $slug = $request->session()->get(PartnerAccess::SESSION_KEY);

        if ($user instanceof User && is_string($slug)) {
            $entry = $this->access->entries($request)[$slug] ?? null;

            if ($entry === null) {
                $request->session()->forget(PartnerAccess::SESSION_KEY);
            } else {
                $partner = Partner::query()->findOrFail($entry['partner_id']);
                $request->attributes->set('current_partner', $partner);
                request()->attributes->set('current_partner', $partner);
                View::share(['domain' => $partner->slug, 'partner' => $partner]);
            }
        }

        return $next($request);
    }
}
