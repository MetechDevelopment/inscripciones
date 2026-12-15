<?php

namespace App\Services;

use Illuminate\Http\Request;
use Spatie\Multitenancy\Models\Tenant;
use Spatie\Multitenancy\TenantFinder\TenantFinder;

class DomainTenantFinder extends TenantFinder
{
    public function findForRequest(Request $request): ?Tenant
    {
        $host = str_replace('.test', '', request()->getHost());
        $hostNames = explode('.', $host);
        abort_if(count($hostNames) > 3, 500, 'Error, dominio muy largo');

        if (count($hostNames) === 3) {
            array_shift($hostNames);
        }

        $domain = implode('.', $hostNames);

        if (in_array($domain, ['unidadeditorial.es', 'marca.com', 'telva.com', 'elmundo.es', 'expansion.com', 'diariomedico.com'], true)) {
            $domain = 'unidadeditorial.es';
        }

        return Tenant::query()->whereDomain($domain)->first();
    }
}
