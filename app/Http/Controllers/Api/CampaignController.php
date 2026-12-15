<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CampaignCollection;
use App\Models\Campaign;
use Illuminate\Database\Eloquent\Builder;

class CampaignController extends Controller
{
    public function index(): CampaignCollection
    {
        $campaigns = Campaign::query()->whereHas('products', function (Builder $query): void {
            $query->where('end_date', '>=', now());
        })->get();

        return new CampaignCollection($campaigns);
    }
}
