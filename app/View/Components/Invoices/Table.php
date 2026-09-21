<?php

namespace App\View\Components\Invoices;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\View\Component;

class Table extends Component
{
    public $invoices;
    public $toggle;
    public bool $editable;

    /**
     * Create a new component instance.
     *
     * @return void
     */
    public function __construct(Collection $invoices, bool $toggle = false, bool $editable = false)
    {
        $this->invoices = $invoices;
        $this->toggle = $toggle;
        $this->editable = $editable;
    }

    /**
     * Get the view / contents that represent the component.
     *
     * @return \Illuminate\Contracts\View\View|string
     */
    public function render()
    {
        return view('components.invoices.table');
    }
}
