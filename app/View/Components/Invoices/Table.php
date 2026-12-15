<?php

declare(strict_types=1);

namespace App\View\Components\Invoices;

use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\View\Component;

class Table extends Component
{
    public function __construct(public Collection $invoices, public bool $editable = false) {}

    public function render(): View
    {
        return view('components.invoices.table');
    }
}
