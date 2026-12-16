<?php

declare(strict_types=1);

namespace App\Rules;

use App\Models\Product;
use App\Models\Registration;
use Illuminate\Contracts\Validation\Rule;
use Illuminate\Http\Request;

class MaxRegistrations implements Rule
{
    public Request $request;

    /**
     * Create a new rule instance.
     */
    public function __construct(Request $request)
    {
        $this->request = $request;
    }

    /**
     * Determine if the validation rule passes.
     *
     * @param  string  $attribute
     */
    public function passes(mixed $attribute, mixed $value): bool
    {
        $count = [];

        foreach ($this->request->products as $productId) {
            if (! is_int($productId) && ! is_string($productId)) {
                return false;
            }

            $count[$productId] = isset($count[$productId]) ? $count[$productId] + 1 : 1;

            $product = Product::query()->findOrFail($productId);

            $registrationCount = Registration::query()->where('product_id', $product->id)
                ->where('user_id', $this->request->user_id)
                ->count();

            if ($registrationCount >= $product->max_quantity && $product->max_quantity > 0) {
                return false;
            }
        }

        foreach ($count as $productId => $quantity) {
            $product = Product::query()->findOrFail($productId);
            if ($quantity > $product->max_quantity && $product->max_quantity !== 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * Get the validation error message.
     */
    public function message(): string
    {
        return 'No se puede registrar dos veces al mismo evento.';
    }
}
