<?php

namespace App\Livewire\Products;

use App\Models\Campaign;
use App\Models\Partner;
use App\Models\Product;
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

    #[Url]
    public string $campaign = '';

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
        $this->reset('campaign');
        $this->resetPage();
    }

    public function updatedCampaign(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'partner', 'campaign']);
        $this->resetPage();
    }

    public function render(): View
    {
        abort_unless(in_array(auth()->user()?->role, ['admin', 'financial', 'superadmin'], true), 403);

        $campaigns = Campaign::query()
            ->when($this->partner !== '', fn (Builder $query) => $query->where('partner_id', $this->partner))
            ->orderBy('name')->get(['id', 'name']);

        $products = Product::query()->with('campaign.partner')
            ->whereHas('campaign', function (Builder $query): void {
                $query->when($this->partner !== '', fn (Builder $query) => $query->where('partner_id', $this->partner));
            })
            ->when($this->campaign !== '', fn (Builder $query) => $query->where('campaign_id', $this->campaign))
            ->when(trim($this->search) !== '', function (Builder $query): void {
                $query->whereAny(['products.name', 'products.product_id'], 'like', '%'.trim($this->search).'%');
            })
            ->latest('created_at')->orderByDesc('id')->paginate(20);

        return view('livewire.products.table', [
            'products' => $products,
            'campaigns' => $campaigns,
            'partners' => Partner::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
