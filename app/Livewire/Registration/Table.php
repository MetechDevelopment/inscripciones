<?php

namespace App\Livewire\Registration;

use App\Exports\Registrations;
use App\Models\Product;
use App\Models\Registration;
use App\Models\User;
use App\Notifications\RegistrationDenied;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel as MaatwebsiteExcel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class Table extends Component
{
    use WithPagination;

    private const int PAGE_SIZE = 50;

    protected string $paginationTheme = 'tailwind';

    #[Url]
    public string $status = '';

    public string $type = '';

    public string $search = '';

    public Product $product;

    /** @var array<int, int|string> */
    public array $selectedRegistrations = [];

    public bool $selectedAllRegistrations = false;

    public ?string $bulkFeedback = null;

    public function updatedSearch(): void
    {
        $this->resetTableState();
    }

    public function updatedStatus(): void
    {
        $this->resetTableState();
    }

    public function updatedType(): void
    {
        $this->resetTableState();
    }

    public function render(): Factory|View
    {
        $registrations = $this->filteredRegistrations()
            ->with(['user', 'checkout.invoice', 'checkout' => fn (BelongsTo $query) => $query->withCount('registrations')])
            ->paginate(self::PAGE_SIZE);

        $selection = $this->selectedRegistrations === [] ? new Collection : $this->productRegistrations()
            ->with('checkout')->whereKey($this->selectedRegistrations)->get();
        $selectedPurchases = $selection->pluck('checkout_id')->unique();
        $mixedSelection = $selection->pluck('status')->unique()->count() > 1;
        $availableBulkActions = $this->availableBulkActions($selection);
        $purchaseEntries = $selectedPurchases->isEmpty() ? 0 : Registration::query()->whereIn('checkout_id', $selectedPurchases)->count();

        $types = $this->productRegistrations()->distinct()->orderBy('type')->pluck('type');
        $statusCounts = $this->productRegistrations()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('livewire.registration.table', ['registrations' => $registrations, 'types' => $types, 'statusCounts' => $statusCounts, 'selectedPurchases' => $selectedPurchases, 'purchaseEntries' => $purchaseEntries, 'mixedSelection' => $mixedSelection, 'availableBulkActions' => $availableBulkActions]);
    }

    public function setStatus(string $value): void
    {
        $this->status = $value;
        $this->resetTableState();
    }

    public function setType(string $value): void
    {
        $this->type = $value;
        $this->resetTableState();
    }

    /**
     * @return Builder<Registration>
     */
    private function productRegistrations(): Builder
    {
        return Registration::query()->where('product_id', $this->product->id)
            ->whereHas('checkout', function (Builder $query): void {
                $query->where('amount', '>=', 0);
            });
    }

    /**
     * @return Builder<Registration>
     */
    private function filteredRegistrations(): Builder
    {
        return $this->productRegistrations()
            ->when($this->type, function (Builder $query): void {
                $query->where('type', $this->type);
            })
            ->when($this->status, function (Builder $query): void {
                $query->where('status', $this->status);
            })
            ->when($this->search, function (Builder $query): void {
                $query->whereHas('user', function (Builder $query): void {
                    $query->where('users.name', 'like', sprintf('%%%s%%', $this->search))
                        ->orWhere('users.last_name', 'like', sprintf('%%%s%%', $this->search))
                        ->orWhere('users.email', 'like', sprintf('%%%s%%', $this->search))
                        ->orWhere('users.company', 'like', sprintf('%%%s%%', $this->search))
                        ->orWhere('users.position', 'like', sprintf('%%%s%%', $this->search));
                });
            })
            ->latest()->orderByDesc('id');
    }

    public function updatedSelectedAllRegistrations(): void
    {
        $this->bulkFeedback = null;
        $this->selectedRegistrations = $this->selectedAllRegistrations
            ? $this->filteredRegistrations()->forPage($this->getPage(), self::PAGE_SIZE)->pluck('id')->filter(static fn (mixed $id): bool => is_int($id) || is_string($id))->all()
            : [];
    }

    public function updatedSelectedRegistrations(): void
    {
        $this->bulkFeedback = null;
        $visible = $this->filteredRegistrations()->forPage($this->getPage(), self::PAGE_SIZE)->pluck('id');
        $this->selectedAllRegistrations = $visible->isNotEmpty() && $visible->diff($this->selectedRegistrations)->isEmpty();
    }

    public function selectAllResults(): void
    {
        $this->bulkFeedback = null;
        $this->selectedRegistrations = $this->filteredRegistrations()->pluck('id')->filter(static fn (mixed $id): bool => is_int($id) || is_string($id))->all();
        $this->selectedAllRegistrations = $this->selectedRegistrations !== [];
    }

    public function updatedPaginators(): void
    {
        $this->clearSelectedRegistrations();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status', 'type');
        $this->resetTableState();
    }

    public function acceptRegistrations(): void
    {
        if ($this->selectedRegistrations === []) {
            return;
        }

        $registrations = $this->productRegistrations()
            ->with('checkout')
            ->whereIn('id', $this->selectedRegistrations)
            ->get();

        if (! $this->canApplyBulkAction($registrations, 'accept')) {
            return;
        }

        $checkouts = $registrations->pluck('checkout')->filter()->unique('id');
        $applied = 0;
        $skipped = 0;

        foreach ($checkouts as $checkout) {
            if ($checkout->amount > 0 && $checkout->canApply('accept')) {
                $checkout->apply('accept');
            } elseif ($checkout->canApply('pay')) {
                $checkout->apply('pay');
            } else {
                $skipped++;

                continue;
            }

            $checkout->save();
            $applied++;
        }

        $this->clearSelectedRegistrations();
        $this->bulkFeedback = sprintf('Compras aceptadas: %d. Omitidas: %d.', $applied, $skipped);
    }

    public function denyRegistrations(): void
    {
        if ($this->selectedRegistrations === []) {
            return;
        }

        $registrations = $this->productRegistrations()
            ->with(['checkout', 'user'])
            ->whereIn('id', $this->selectedRegistrations)
            ->get();

        $applied = 0;
        $skipped = 0;

        if (! $this->canApplyBulkAction($registrations, 'deny')) {
            return;
        }

        $paidRegistrations = $registrations->filter(
            fn (Registration $registration): bool => $registration->checkout !== null && $registration->checkout->amount > 0
        );

        foreach ($paidRegistrations->pluck('checkout')->filter()->unique('id') as $checkout) {
            if ($checkout->canApply('deny')) {
                $checkout->apply('deny');
                $checkout->save();
                $applied++;
            } else {
                $skipped++;
            }
        }

        $freeRegistrations = $registrations->filter(
            fn (Registration $registration): bool => $registration->checkout !== null && (float) $registration->checkout->amount === 0.0
        );

        foreach ($freeRegistrations as $registration) {
            $registration->deny();
            $registration->user->notify(new RegistrationDenied($registration));
            $applied++;
        }

        $this->clearSelectedRegistrations();
        $this->bulkFeedback = sprintf('Denegaciones aplicadas: %d. Omitidas: %d.', $applied, $skipped);
    }

    public function verifyRegistrations(): void
    {
        if ($this->selectedRegistrations === []) {
            return;
        }

        $registrations = $this->productRegistrations()
            ->with('checkout')
            ->whereIn('id', $this->selectedRegistrations)
            ->get();

        if (! $this->canApplyBulkAction($registrations, 'verify')) {
            return;
        }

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

        $this->clearSelectedRegistrations();
        $this->bulkFeedback = sprintf('Se verificaron %d inscripciones y se omitieron %d.', $applied, $skipped);
    }

    /**
     * @param  Collection<int, Registration>  $registrations
     * @return list<string>
     */
    private function availableBulkActions(Collection $registrations): array
    {
        if ($registrations->isEmpty() || $registrations->pluck('status')->unique()->count() !== 1) {
            return [];
        }

        $status = $registrations->first()->status;
        $actions = [];

        if (in_array($status, ['new', 'denied'], true) && $registrations->every(
            fn (Registration $registration): bool => $registration->checkout->canApply($registration->checkout->amount > 0 ? 'accept' : 'pay')
        )) {
            $actions[] = 'accept';
        }

        if ($status !== 'denied' && $registrations->every(
            fn (Registration $registration): bool => (float) $registration->checkout->amount === 0.0 || $registration->checkout->canApply('deny')
        )) {
            $actions[] = 'deny';
        }

        if (in_array($status, ['paid', 'pending'], true)) {
            $actions[] = 'verify';
        }

        return $actions;
    }

    /**
     * @param  Collection<int, Registration>  $registrations
     */
    private function canApplyBulkAction(Collection $registrations, string $action): bool
    {
        if ($registrations->pluck('status')->unique()->count() > 1) {
            return false;
        }

        if (! in_array($action, $this->availableBulkActions($registrations), true)) {
            $this->bulkFeedback = 'Esta acción no está disponible para el estado actual de las inscripciones seleccionadas.';

            return false;
        }

        return true;
    }

    private function clearSelectedRegistrations(): void
    {
        $this->selectedRegistrations = [];
        $this->selectedAllRegistrations = false;
    }

    public function exportRegistrations(): BinaryFileResponse
    {
        $registrations = $this->filteredRegistrations()->get();

        $export = new Registrations($registrations);

        return MaatwebsiteExcel::download($export, Str::slug($this->product->name).'.xlsx');
    }

    public function removeCanapero(int $id): void
    {
        $user = User::query()->findOrFail($id);
        Gate::authorize('update', $user);

        $user->status = '';
        $user->save();
    }

    private function resetTableState(): void
    {
        $this->bulkFeedback = null;
        $this->resetPage();
        $this->selectedAllRegistrations = false;
        $this->selectedRegistrations = [];
    }
}
