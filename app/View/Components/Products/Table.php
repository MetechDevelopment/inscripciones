<?php

declare(strict_types=1);

namespace App\View\Components\Products;

use App\Models\Product;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\View\Component;

class Table extends Component
{
    /**
     * @var Collection<int, Product>
     */
    public Collection $products;

    /**
     * Create a new component instance.
     *
     * @param  Collection<int, Product>  $products
     * @param  array<string, string|int>  $context
     */
    public function __construct(Collection $products, public array $context = [])
    {
        $this->products = $products;
    }

    /**
     * Get the view / contents that represent the component.
     */
    public function render(): View
    {
        return view('components.products.table');
    }
}
