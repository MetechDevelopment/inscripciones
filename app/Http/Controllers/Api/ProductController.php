<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Registration;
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

    public function show(Request $request, Product $product)
    {
        if ($request->has('filter')) {
            $registrations = Registration::query()
                ->where('product_id', $product->id)
                ->where('status', 'paid')
                ->where(function ($q) use ($request) {
                    foreach ($request->filter as $key => $value) {
                        if ($key === 'metadata' && strpos($value, ',') !== false) {
                            $value = explode(',', $value);

                            if (is_array($value) && count($value) === 2) {
                                $q->where("$key->{$value[0]}", $value[1]);
                            }
                        } else {
                            $q->where($key, $value);
                        }
                    }
                })
                ->count();
        } else {
            $registrations = $product->registrations_paid_count;
        }

        return [
            'product' => $product,
            'registrations' => $registrations,
        ];
    }
}
