<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ProductIndexRequest;
use App\Http\Resources\ProductResource;
use App\Models\Campaign;
use App\Models\Product;
use Illuminate\Http\JsonResponse;

class ProductController extends Controller
{
    public function index(ProductIndexRequest $request): JsonResponse
    {
        $products = Product::query()->with('campaign:id,public_id')->where('end_date', '>=', now());

        if ($request->filled('mode')) {
            $products->where('mode', $request->validated('mode'));
        }

        if ($request->filled('campaign_id')) {
            $products->where('campaign_id', Campaign::query()->select('id')->where('public_id', $request->validated('campaign_id')));
        }

        return response()->json(ProductResource::collection($products->oldest('start_date')->get())->resolve($request));
    }
}
