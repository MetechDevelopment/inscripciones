<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CampaignCollection;
use App\Models\Campaign;

class CampaignController extends Controller
{
    public function index(): CampaignCollection
    {
        $campaigns = Campaign::active()->get();

        return new CampaignCollection($campaigns);
    }
}
