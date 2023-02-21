<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Campaign;
use App\Models\User;
use App\Http\Resources\CampaignCollection;

class CampaignController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $campaigns = Campaign::active()->get();

        return new CampaignCollection($campaigns);
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function user(Request $request, Campaign $campaign)
    {
        $email = $request->email;
        $user = User::where('email', $email)->firstOrFail();

        return $campaign->products()->whereHas('registrations', function ($query) use ($user) {
            $query->where('user_id', $user->id);
        })->pluck('id');
    }
}
