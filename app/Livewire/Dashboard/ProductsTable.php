<?php

namespace App\Livewire\Dashboard;

use App\Models\Campaign;
use App\Models\Partner;
use App\Models\Product;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * @property-read EloquentCollection<int, Campaign> $campaigns
 * @property-read array<int, int|string> $activeCampaignIds
 * @property-read LengthAwarePaginator<int, Product> $products
 */
class ProductsTable extends Component
{
    use WithPagination;

    #[Locked]
    public int $partnerId;

    #[Url]
    public string $search = '';

    #[Url]
    public string $campaign = '';

    public function mount(Partner $partner): void
    {
        $this->partnerId = $partner->getKey();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedCampaign(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'campaign']);
        $this->resetPage();
    }

    /** @return EloquentCollection<int, Campaign> */
    #[Computed]
    public function campaigns(): EloquentCollection
    {
        return Campaign::query()
            ->where('partner_id', $this->partnerId)
            ->active()
            ->orderBy('name')
            ->get(['campaigns.id', 'campaigns.name']);
    }

    /** @return array<int, int|string> */
    #[Computed]
    public function activeCampaignIds(): array
    {
        return $this->campaigns->modelKeys();
    }

    /** @return LengthAwarePaginator<int, Product> */
    #[Computed]
    public function products(): LengthAwarePaginator
    {
        if ($this->activeCampaignIds === []) {
            return Product::query()->whereRaw('1 = 0')->paginate(12);
        }

        return Product::query()
            ->select([
                'id',
                'name',
                'price',
                'status',
                'end_date',
                'campaign_id',
            ])
            ->with('campaign:id,name')
            ->withCount([
                'registrations as new_registrations_count' => fn (Builder $query) => $query->where('status', 'new'),
                'registrations as accepted_registrations_count' => fn (Builder $query) => $query->whereNotIn('status', ['new', 'cancelled', 'denied']),
                'registrations as paid_registrations_count' => fn (Builder $query) => $query->where('status', 'paid'),
                'registrations as pending_registrations_count' => fn (Builder $query) => $query->whereIn('status', ['accepted', 'pending']),
            ])
            ->whereIn('campaign_id', $this->activeCampaignIds)
            ->active()
            ->when($this->campaign !== '', fn (Builder $query) => $query->where('campaign_id', $this->campaign))
            ->when($this->search !== '', function (Builder $query): void {
                $search = sprintf('%%%s%%', trim($this->search));

                $query->where(function (Builder $nestedQuery) use ($search): void {
                    $nestedQuery->where('name', 'like', $search)
                        ->orWhereHas('campaign', fn (Builder $campaignQuery) => $campaignQuery->where('name', 'like', $search));
                });
            })
            ->orderBy('end_date')
            ->paginate(12);
    }

    public function render(): Factory|View
    {
        return view('livewire.dashboard.products-table', [
            'campaigns' => $this->campaigns,
            'products' => $this->products,
        ]);
    }
}
