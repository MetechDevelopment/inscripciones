<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CampaignCollection;
use App\Models\Campaign;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class CampaignController extends Controller
{
    public function index(): CampaignCollection
    {
        $campaigns = Campaign::active()->get();

        return new CampaignCollection($campaigns);
    }

    public function user(Request $request, Campaign $campaign): Collection
    {
        $email = $request->email;
        $user = User::where('email', $email)->firstOrFail();

        return $campaign->products()->whereHas('registrations', function ($query) use ($user) {
            $query->where('user_id', $user->id);
        })->pluck('id');
    }
}
