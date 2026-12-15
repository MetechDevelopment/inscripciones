<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\CampaignPageRequest;
use App\Models\Campaign;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;

class PageController extends Controller
{
    public function terminos(CampaignPageRequest $request): Factory|View
    {
        $campaign = Campaign::query()->where('public_id', $request->validated('c'))->firstOrFail();

        return view('terminos', [
            'campaign' => $campaign,
        ]);
    }

    public function politica(CampaignPageRequest $request): Factory|View
    {
        $campaign = Campaign::query()->where('public_id', $request->validated('c'))->firstOrFail();

        return view('politica', [
            'campaign' => $campaign,
        ]);
    }
}
