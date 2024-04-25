<?php

namespace App\Http\Livewire\Registration;

use App\Exports\Registrations;
use App\Models\Product;
use App\Models\Registration;
use App\Notifications\RegistrationDenied;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel as MaatwebsiteExcel;

class Table extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    public string $status = '';

    public string $search = '';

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
            ->when($this->search, function (Builder $query) {
                $query->whereHas('user', function (Builder $query) {
                    $query->where('users.name', 'like', "%$this->search%")
                        ->orWhere('users.email', 'like', "%$this->search%")
                        ->orWhere('users.company', 'like', "%$this->search%")
                        ->orWhere('users.position', 'like', "%$this->search%");
                });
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

    public function acceptRegistrations(): void
    {
        $registrations = Registration::findMany($this->selectedRegistrations);

        foreach ($registrations as $registration) {
            $checkout = $registration->checkout;
            if ($registration->status !== 'paid') {
                if ($this->product->price > 0 && $checkout->canApply('accept')) {
                    $checkout->apply('accept');
                } else {
                    if ($checkout->canApply('pay')) {
                        $checkout->apply('pay');
                    }
                }
                $checkout->save();
            }
        }

        $this->selectedRegistrations = [];
    }

    public function denyRegistrations(): void
    {
        $registrations = Registration::findMany($this->selectedRegistrations);

        foreach ($registrations as $registration) {
            if ($registration->checkout->amount > 0) {
                if ($registration->checkout->canApply('deny')) {
                    $registration->checkout->apply('deny');
                    $registration->checkout->save();
                }
            } else {
                $registration->deny();
                $registration->user->notify(new RegistrationDenied($registration));
            }
        }

        $this->selectedRegistrations = [];
    }

    public function exportRegistrations()
    {
        $registrations = Registration::where('product_id', $this->product->id)
            ->whereHas('checkout', function (Builder $query) {
                $query->where('amount', '>=', 0);
            })
            ->when($this->status, function (Builder $query) {
                $query->where('status', $this->status);
            })
            ->latest()
            ->get();

        $export = new Registrations($registrations);

        return MaatwebsiteExcel::download($export, Str::slug($this->product->name).'.xlsx');
    }
}
