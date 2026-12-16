<?php

declare(strict_types=1);

namespace App\View\Components\Partners;

use App\Models\Partner;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\View\Component;

class Table extends Component
{
    /**
     * @var Collection<int, Partner>
     */
    public Collection $partners;

    /**
     * Create a new component instance.
     *
     * @param  Collection<int, Partner>  $partners
     */
    public function __construct(Collection $partners)
    {
        $this->partners = $partners;
    }

    /**
     * Get the view / contents that represent the component.
     */
    public function render(): View
    {
        return view('components.partners.table');
    }
}
