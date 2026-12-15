<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use Illuminate\Http\Request;

class IIICongresoTelvaController extends Controller
{
    /**
     * @return mixed[]
     */
    public function index(Request $request): array
    {
        $campaign = Campaign::query()->find(13);
        abort_if($campaign === null, 404);

        $capacity = [];

        foreach ($campaign->products as $product) {
            $capacity[$product->id] = $product->registrations_paid_count;
        }

        return $capacity;
    }
}
