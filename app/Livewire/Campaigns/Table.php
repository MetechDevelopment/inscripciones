<?php

namespace App\Livewire\Campaigns;

use App\Models\Campaign;
use App\Models\Partner;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Table extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url(keep: true)]
    public string $partner = '';

    public function mount(): void
    {
        if (! request()->query->has('partner')) {
            $this->partner = (string) Partner::query()->current()->firstOrFail()->getKey();
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedPartner(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'partner']);
        $this->resetPage();
    }

    public function render(): View
    {
        abort_unless(in_array(auth()->user()?->role, ['admin', 'financial', 'superadmin'], true), 403);

        $campaigns = Campaign::query()->with('partner')
            ->when($this->partner !== '', fn (Builder $query) => $query->where('partner_id', $this->partner))
            ->when(trim($this->search) !== '', function (Builder $query): void {
                $term = '%'.trim($this->search).'%';
                $query->where(function (Builder $query) use ($term): void {
                    $query->where('name', 'like', $term)
                        ->orWhereHas('partner', function (Builder $query) use ($term): void {
                            $query->where('name', 'like', $term);
                        });
                });
            })
            ->latest('created_at')->orderByDesc('id')->paginate(20);

        return view('livewire.campaigns.table', [
            'campaigns' => $campaigns,
            'partners' => Partner::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
