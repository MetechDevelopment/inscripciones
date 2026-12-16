<?php

namespace App\Livewire\Invoices;

use App\Models\Invoice;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use UnexpectedValueException;

class Table extends Component
{
    use WithPagination;

    #[Locked]
    public bool $billed = false;

    #[Locked]
    public ?int $campaignId = null;

    #[Url(except: 'pending')]
    public string $section = 'pending';

    #[Url]
    public string $search = '';

    public int $perPage = 25;

    public function mount(bool $billed = false, ?int $campaignId = null): void
    {
        $this->section = $billed ? 'billed' : 'pending';
        $this->billed = $billed;
        $this->campaignId = $campaignId;
    }

    public function updatedSection(): void
    {
        abort_unless(in_array($this->section, ['pending', 'sent', 'billed'], true), 422);
        $this->billed = $this->section === 'billed';
        $this->resetPage($this->pageName());
    }

    public function updatedSearch(): void
    {
        $this->resetPage($this->pageName());
    }

    public function updatedPerPage(): void
    {
        $this->resetPage($this->pageName());
    }

    public function render(): View
    {
        abort_unless(in_array(auth()->user()?->role, ['admin', 'financial', 'superadmin'], true), 403);
        abort_unless(in_array($this->perPage, [25, 50, 100], true), 422);

        abort_unless(in_array($this->section, ['pending', 'sent', 'billed'], true), 422);
        $this->billed = $this->section === 'billed';

        $query = Invoice::query()
            ->with(['checkout.products', 'checkout.user', 'address'])
            ->whereHas('checkout', function (Builder $query): void {
                if ($this->campaignId !== null && $this->campaignId !== 0) {
                    $query->whereHas('products', function (Builder $query): void {
                        $query->where('campaign_id', $this->campaignId)
                            ->whereHas('campaign', function (Builder $query): void {
                                $query->whereIn('partner_id', Invoice::PARTNERS_UE);
                            });
                    });
                }
            });

        $batchIds = $this->section === 'pending' ? Invoice::billingBatch()->orderBy('id')->pluck('id') : collect();

        $query->when(trim($this->search) !== '', function (Builder $query): void {
            $terms = preg_split('/\s+/u', trim($this->search));

            throw_if($terms === false, UnexpectedValueException::class, 'Unable to split search terms.');

            foreach ($terms as $word) {
                $term = '%'.$word.'%';
                $query->where(function (Builder $query) use ($term): void {
                    $query->where('number', 'like', $term)
                        ->orWhereHas('checkout.user', function (Builder $query) use ($term): void {
                            $query->whereAny(['name', 'last_name', 'email'], 'like', $term);
                        })
                        ->orWhereHas('checkout.products', function (Builder $query) use ($term): void {
                            $query->where('products.name', 'like', $term);
                        });
                });
            }
        });

        $lists = [
            'pending' => (clone $query)->whereNull('billed_at')->whereNull('number')->where('to_bill', true)
                ->whereHas('checkout', fn (Builder $query) => $query->where('amount', '!=', 0)),
            'sent' => (clone $query)->whereNotNull('billed_at')->whereNull('number'),
            'billed' => (clone $query)->whereNotNull('billed_at')->whereNotNull('number'),
        ];
        $totals = [];
        foreach ($lists as $section => $list) {
            $totals[$section] = (clone $list)->selectRaw('? as section, count(*) as total', [$section]);
        }
        $counts = $totals['pending']->unionAll($totals['sent'])->unionAll($totals['billed'])->toBase()->pluck('total', 'section');

        $invoices = $lists[$this->section]
            ->when($this->billed, fn (Builder $query) => $query->latest('billed_at'))
            ->orderByDesc('id')
            ->paginate($this->perPage, pageName: $this->pageName(), total: (int) $counts[$this->section]);

        return view('livewire.invoices.table', [
            'invoices' => $invoices,
            'counts' => $counts,
            'batchCount' => $batchIds->count(),
            'batchSignature' => hash('sha256', $batchIds->implode(',')),
        ]);
    }

    private function pageName(): string
    {
        return $this->section.'-page';
    }
}
