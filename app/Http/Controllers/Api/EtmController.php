<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class EtmController extends Controller
{
    public function index(Request $request)
    {
        $campaign = Campaign::find(9);

        $capacity = [];

        foreach ($campaign->products as $product) {
            $capacity[$product->id] = $product->registrations_paid_count;
        }

        return $capacity;
    }
}
