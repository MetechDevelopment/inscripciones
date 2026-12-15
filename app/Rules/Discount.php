<?php

namespace App\Rules;

use App\Models\Checkout;
use App\Models\Discount as DiscountModel;
use Illuminate\Contracts\Validation\Rule;

class Discount implements Rule
{
    /**
     * @var Checkout
     */
    public $checkout;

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
     * @param  mixed  $value
     * @return bool
     */
    public function passes($attribute, $value)
    {
        $discount = DiscountModel::query()->where('code', $value)
            ->first();

        return $discount && $discount->applicable($this->checkout);
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        return 'Código de descuento no válido';
    }
}
