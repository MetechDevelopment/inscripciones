<?php

declare(strict_types=1);

namespace App\Rules;

use App\Models\Product;
use Illuminate\Contracts\Validation\Rule;

class ProductNotEnded implements Rule
{
    public function passes($attribute, $value): bool
    {
        return ! Product::query()->whereKey($value)->where('end_date', '<', now())->exists();
    }

    public function message(): string
    {
        return 'No se puede registrar en un evento que ya ha finalizado.';
    }
}
