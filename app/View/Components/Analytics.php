<?php

declare(strict_types=1);

namespace App\View\Components;

use App\Models\Campaign;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class Analytics extends Component
{
    public Campaign $campaign;

    /**
     * @var array{payment_method_evento?: string, prod_name_evento?: string|false, prod_quantity_evento?: string, prod_unitprice_evento?: string, prod_totalamount_evento?: float|int|numeric-string, prod_promo_evento?: int}
     */
    public array $checkout;

    /**
     * Create a new component instance.
     *
     * @param  array{payment_method_evento?: string, prod_name_evento?: string|false, prod_quantity_evento?: string, prod_unitprice_evento?: string, prod_totalamount_evento?: float|int|numeric-string, prod_promo_evento?: int}  $checkout
     */
    public function __construct(Campaign $campaign, array $checkout = [])
    {
        $this->campaign = $campaign;
        $this->checkout = $checkout;
    }

    /**
     * Get the view / contents that represent the component.
     */
    public function render(): View
    {
        return view('components.analytics');
    }
}
