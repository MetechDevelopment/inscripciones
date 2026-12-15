<?php

declare(strict_types=1);

namespace App\View\Components\Registrations;

use App\Models\Product;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\Component;

class Table extends Component
{
    /**
     * @var LengthAwarePaginator
     */
    public $registrations;

    public ?Product $product;

    /**
     * @var bool
     */
    public $showProduct;

    /**
     * Create a new component instance.
     */
    public function __construct(LengthAwarePaginator $registrations, ?Product $product = null, bool $showProduct = true)
    {
        $this->registrations = $registrations;
        $this->product = $product;
        $this->showProduct = $showProduct;
    }

    /**
     * Get the view / contents that represent the component.
     *
     * @return View|string
     */
    public function render()
    {
        return view('components.registrations.table');
    }
}
