<?php

namespace App\Http\Livewire\Registration;

use App\Models\Product;
use App\Models\Registration;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;
use Livewire\WithPagination;

class Table extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    public string $status = '';
    public Product $product;
    public array $selectedRegistrations = [];
    public bool $selectedAllRegistrations = false;

    public function render()
    {
        $registrations = Registration::where('product_id', $this->product->id)
            ->whereHas('checkout', function (Builder $query) {
                $query->where('amount', '>=', 0);
            })
            ->when($this->status, function (Builder $query) {
                $query->where('status', $this->status);
            })
            ->latest()
            ->paginate(50);

        return view('livewire.registration.table', compact('registrations'));
    }

    public function setStatus($value)
    {
        $this->status = $value;
    }

    public function updatedSelectedAllRegistrations()
    {
        if ($this->selectedAllRegistrations) {
            $registrations = Registration::where('product_id', $this->product->id)
                ->whereHas('checkout', function (Builder $query) {
                    $query->where('amount', '>=', 0);
                })
                ->when($this->status, function (Builder $query) {
                    $query->where('status', $this->status);
                })
                ->latest()
                ->get();

            $this->selectedRegistrations = $registrations->pluck('id')->toArray();
        } else {
            $this->selectedRegistrations = [];
        }
    }

    public function acceptRegistrations()
    {
        $registrations = Registration::findMany($this->selectedRegistrations);

        foreach ($registrations as $registration) {
            if($registration->status !== 'paid') {
                if($this->product->price > 0) {
                    $registration->checkout->apply('accept');
                } else {
                    $registration->checkout->apply('pay');
                }
                $registration->checkout->save();
            }
        }

        $this->selectedRegistrations = [];
    }

    public function denyRegistrations()
    {
        $registrations = Registration::findMany($this->selectedRegistrations);

        foreach ($registrations as $registration) {
            if($registration->status === 'new') {
                $registration->checkout->apply('deny');
                $registration->checkout->save();
            }
        }

        $this->selectedRegistrations = [];
    }

    public function exportRegistrations()
    {
        //
    }
}
