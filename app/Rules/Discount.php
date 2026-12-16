<?php

declare(strict_types=1);

namespace App\Rules;

use App\Models\Checkout;
use App\Models\Discount as DiscountModel;
use Illuminate\Contracts\Validation\Rule;

class Discount implements Rule
{
    public Checkout $checkout;

    /**
     * Create a new rule instance.
     */
    public function __construct(Checkout $checkout)
    {
        $this->checkout = $checkout;
    }

    /**
     * Determine if the validation rule passes.
     *
     * @param  string  $attribute
     */
    public function passes(mixed $attribute, mixed $value): bool
    {
        $discount = DiscountModel::query()->where('code', $value)
            ->first();

        return $discount !== null && $discount->applicable($this->checkout);
    }

    /**
     * Get the validation error message.
     */
    public function message(): string
    {
        return 'Código de descuento no válido';
    }
}
