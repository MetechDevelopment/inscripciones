<?php

declare(strict_types=1);

namespace App\View\Components\Products;

use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\View\Component;

class Table extends Component
{
    /**
     * @var Collection
     */
    public $products;

    /**
     * Create a new component instance.
     */
    public function __construct(Collection $products, public array $context = [])
    {
        $this->products = $products;
    }

    /**
     * Get the view / contents that represent the component.
     *
     * @return View|string
     */
    public function render()
    {
        return view('components.products.table');
    }
}
