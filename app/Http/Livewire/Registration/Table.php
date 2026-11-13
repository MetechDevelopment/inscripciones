<?php

namespace App\Http\Livewire\Registration;

use App\Exports\Registrations;
use App\Models\Checkout;
use App\Models\Product;
use App\Models\Registration;
use App\Models\User;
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

    public string $type = '';

    public string $search = '';

    public Product $product;

    public array $selectedRegistrations = [];

    public bool $selectedAllRegistrations = false;

    public ?string $bulkFeedback = null;

    public function render()
    {
        $registrations = Registration::where('product_id', $this->product->id)
            ->whereHas('checkout', function (Builder $query) {
                $query->where('amount', '>=', 0);
            })
            ->when($this->type, function (Builder $query) {
                $query->where('type', $this->type);
            })
            ->when($this->status, function (Builder $query) {
                $query->where('status', $this->status);
            })
            ->when($this->search, function (Builder $query) {
                $query->whereHas('user', function (Builder $query) {
                    $query->where('users.name', 'like', "%$this->search%")
                        ->orWhere('users.last_name', 'like', "%$this->search%")
                        ->orWhere('users.email', 'like', "%$this->search%")
                        ->orWhere('users.company', 'like', "%$this->search%")
                        ->orWhere('users.position', 'like', "%$this->search%");
                });
            })
            ->latest()
            ->paginate(50);

        $types = Registration::select('checkout_id', 'type', 'product_id')
            ->where('product_id', $this->product->id)
            ->whereHas('checkout', function (Builder $query) {
                $query->where('amount', '>=', 0);
            })
            ->groupBy('type')
            ->pluck('type')
            ->unique()
            ->toArray();

        return view('livewire.registration.table', compact('registrations', 'types'));
    }

    public function setStatus($value)
    {
        $this->status = $value;
    }

    public function setType($value)
    {
        $this->type = $value;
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
        if (empty($this->selectedRegistrations)) {
            return;
        }

        $registrations = Registration::with('checkout')
            ->whereIn('id', $this->selectedRegistrations)
            ->get();

        $checkoutIds = $registrations->pluck('checkout_id')->unique()->values()->toArray();
        $checkouts = Checkout::whereIn('id', $checkoutIds)->get();

        $applied = 0;
        $skipped = 0;

        foreach ($checkouts as $checkout) {
            $hasNonPaid = $registrations->where('checkout_id', $checkout->id)
                ->contains(fn ($reg) => $reg->status !== 'paid');

            if (! $hasNonPaid) {
                $skipped++;
                continue;
            }

            // Temporary recovery for zero-amount checkouts already accepted.
            if ($checkout->amount == 0 && $checkout->status === 'accepted' && $checkout->canApply('invite')) {
                $checkout->apply('invite');
                $checkout->save();
                $applied++;
            } elseif ($checkout->amount > 0 && $checkout->canApply('accept')) {
                $checkout->apply('accept');
                $checkout->save();
                $applied++;
            } elseif ($checkout->canApply('pay')) {
                $checkout->apply('pay');
                $checkout->save();
                $applied++;
            } else {
                $skipped++;
            }
        }

        $this->selectedRegistrations = [];
        $this->selectedAllRegistrations = false;
        $this->bulkFeedback = sprintf(
            'Se aceptaron %d checkout(s) y se omitieron %d.',
            $applied,
            $skipped
        );
    }

    public function denyRegistrations(): void
    {
        if (empty($this->selectedRegistrations)) {
            return;
        }

        $registrations = Registration::with('checkout')
            ->whereIn('id', $this->selectedRegistrations)
            ->get();

        $applied = 0;
        $skipped = 0;

        // Paid registrations (checkout amount > 0) — process unique checkouts
        $paidRegs = $registrations->filter(fn ($reg) => $reg->checkout && $reg->checkout->amount > 0);

        if ($paidRegs->isNotEmpty()) {
            $paidCheckoutIds = $paidRegs->pluck('checkout_id')->unique()->values()->toArray();
            $paidCheckouts = Checkout::whereIn('id', $paidCheckoutIds)->get();

            foreach ($paidCheckouts as $checkout) {
                if ($checkout->canApply('deny')) {
                    $checkout->apply('deny');
                    $checkout->save();
                    $applied++;
                } else {
                    $skipped++;
                }
            }
        }

        // Free registrations (checkout amount = 0) — process each individually
        $freeRegs = $registrations->filter(fn ($reg) => $reg->checkout && $reg->checkout->amount == 0);

        foreach ($freeRegs as $registration) {
            $registration->deny();
            $registration->user->notify(new RegistrationDenied($registration));
            $applied++;
        }

        $this->selectedRegistrations = [];
        $this->selectedAllRegistrations = false;
        $this->bulkFeedback = sprintf(
            'Se denegaron %d checkout(s) y se omitieron %d.',
            $applied,
            $skipped
        );
    }

    public function verifyRegistrations(): void
    {
        if (empty($this->selectedRegistrations)) {
            return;
        }

        $registrations = Registration::with('checkout')
            ->whereIn('id', $this->selectedRegistrations)
            ->get();

        $applied = 0;
        $skipped = 0;

        foreach ($registrations as $registration) {
            if (in_array($registration->status, ['paid', 'pending'], true)) {
                $registration->verify();
                $applied++;
            } else {
                $skipped++;
            }
        }

        $this->selectedRegistrations = [];
        $this->selectedAllRegistrations = false;
        $this->bulkFeedback = sprintf(
            'Se verificaron %d checkout(s) y se omitieron %d.',
            $applied,
            $skipped
        );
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

    public function removeCanapero(int $id): void
    {
        $user = User::findOrFail($id);

        $user->status = '';
        $user->save();
    }
}
