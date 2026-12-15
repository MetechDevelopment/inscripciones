<?php

namespace App\Http\Controllers;

use App\Models\Campaign;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

class CampaignTokenController extends Controller
{
    public function __invoke(Request $request, Campaign $campaign): RedirectResponse
    {
        abort_unless($request->user()?->role === 'superadmin', 403);

        $token = $campaign->getConnection()->transaction(function () use ($campaign): string {
            $campaign = Campaign::query()->lockForUpdate()->findOrFail($campaign->id);
            $token = $campaign->generateRegistrationToken();
            $campaign->save();

            return $token;
        });

        return to_route('campaigns.edit', $campaign)
            ->with('campaign_registration_token.'.$campaign->id, Crypt::encryptString($token));
    }
}
