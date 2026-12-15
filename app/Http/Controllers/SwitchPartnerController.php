<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\SwitchPartnerRequest;
use App\Services\PartnerAccess;
use Illuminate\Http\RedirectResponse;

class SwitchPartnerController extends Controller
{
    public function __invoke(SwitchPartnerRequest $request): RedirectResponse
    {
        $request->session()->put(PartnerAccess::SESSION_KEY, $request->validated('destination'));

        return to_route('dashboard');
    }
}
