<?php

namespace App\Http\Requests\Api;

use App\Rules\MaxRegistrations;
use App\Rules\ProductNotEnded;
use App\Models\Product;
use App\Models\Registration;
use Illuminate\Foundation\Http\FormRequest;

class TrackitRegistrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $products = $this->input('products');

        if (! $products && $this->filled('product_id')) {
            $products = [$this->input('product_id')];
        }

        if (is_array($products)) {
            $products = array_values(array_unique(array_map('intval', $products)));
        }

        $this->merge([
            'products' => $products,
            'type' => $this->input('type', 'asistente'),
            'metadata' => $this->input('metadata', []),
        ]);
    }

    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'products' => ['required_without:product_id', 'array', 'min:1'],
            'products.*' => [
                'required',
                'integer',
                'exists:products,id',
                new ProductNotEnded,
            ],
            'metadata' => ['nullable', 'array'],
            'type' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $productIds = $this->input('products', []);
            $products = Product::query()->whereIn('id', $productIds)->get()->keyBy('id');
            $counts = array_count_values($productIds);

            foreach ($productIds as $productId) {
                $product = $products->get($productId);

                if (! $product) {
                    continue;
                }

                $registrationCount = Registration::query()
                    ->where('product_id', $product->id)
                    ->where('user_id', $this->integer('user_id'))
                    ->count();

                if ($product->max_quantity > 0 && $registrationCount >= $product->max_quantity) {
                    $validator->errors()->add('products', (new MaxRegistrations($this))->message());

                    return;
                }
            }

            foreach ($counts as $productId => $quantity) {
                $product = $products->get($productId);

                if ($product && $product->max_quantity > 0 && $quantity > $product->max_quantity) {
                    $validator->errors()->add('products', (new MaxRegistrations($this))->message());

                    return;
                }
            }
        });
    }
}
