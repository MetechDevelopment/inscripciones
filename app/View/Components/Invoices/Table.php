<?php

declare(strict_types=1);

namespace App\View\Components\Invoices;

use App\Models\Invoice;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\View\Component;

class Table extends Component
{
    /** @param Collection<int, Invoice> $invoices */
    public function __construct(public Collection $invoices, public bool $editable = false) {}

    public function render(): View
    {
        return view('components.invoices.table');
    }
}
