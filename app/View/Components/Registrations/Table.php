<?php

declare(strict_types=1);

namespace App\View\Components\Registrations;

use App\Models\Product;
use App\Models\Registration;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\Component;

class Table extends Component
{
    /**
     * @var LengthAwarePaginator<int, Registration>
     */
    public LengthAwarePaginator $registrations;

    public ?Product $product;

    public bool $showProduct;

    /**
     * Create a new component instance.
     *
     * @param  LengthAwarePaginator<int, Registration>  $registrations
     */
    public function __construct(LengthAwarePaginator $registrations, ?Product $product = null, bool $showProduct = true)
    {
        $this->registrations = $registrations;
        $this->product = $product;
        $this->showProduct = $showProduct;
    }

    /**
     * Get the view / contents that represent the component.
     */
    public function render(): View
    {
        return view('components.registrations.table');
    }
}
