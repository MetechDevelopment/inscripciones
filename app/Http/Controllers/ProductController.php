<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveProductRequest;
use App\Models\Campaign;
use App\Models\Product;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index(): Factory|View
    {
        return view('products.index');
    }

    public function create(Request $request): Factory|View
    {
        return view('products.create', [
            'product' => $request->has('duplicate')
                ? Product::query()->findOrFail($request->integer('duplicate'))
                : null,
            'campaigns' => Campaign::query()->orderBy('name')->get(),
        ]);
    }

    public function store(SaveProductRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['max_quantity'] = $data['max_quantity'] ?? 0;
        $product = Product::query()->create($data);

        return to_route('products.show', ['product' => $product])->with('campaign_token_notice', $product->id);
    }

    public function show(Request $request, Product $product): Factory|View
    {
        return view('products.show', ['product' => $product]);
    }

    public function edit(Product $product): Factory|View
    {
        return view('products.edit', [
            'product' => $product,
            'campaigns' => Campaign::query()->orderBy('name')->get(),
        ]);
    }

    public function update(SaveProductRequest $request, Product $product): RedirectResponse
    {
        $data = $request->validated();
        if (array_key_exists('price', $data)) {
            $data['price'] ??= 0;
        }
        if (array_key_exists('max_quantity', $data)) {
            $data['max_quantity'] ??= 0;
        }
        $product->update($data);

        return to_route('products.show', ['product' => $product]
            + $request->only('from', 'search', 'campaign', 'list_mode', 'list_page', 'catalog_partner', 'catalog_campaign', 'catalog_page'));
    }

    public function destroy(Product $product): RedirectResponse
    {
        $product->delete();

        return to_route('products.index');
    }
}
