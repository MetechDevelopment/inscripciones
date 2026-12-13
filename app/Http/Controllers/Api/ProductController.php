<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'campaign_id' => 'nullable|exists:campaigns,id',
            'mode' => 'nullable|in:online,presencial',
        ]);

        return Product::where(function ($q) use ($request) {
            if ($request->mode) {
                $q->where('mode', $request->mode);
            }
            if ($request->campaign_id) {
                $q->where('campaign_id', $request->campaign_id);
            }
        })->where('end_date', '>=', now())
            ->orderBy('start_date', 'asc')
            ->get();
    }
}
