<?php

namespace App\Http\Controllers;

use App\Models\Checkout;
use App\Models\Invoice;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Registration;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;

class DashboardController extends Controller
{
    public function index(): Factory|View
    {
        $partner = request()->attributes->get('current_partner') ?? Partner::query()->current()->firstOrFail();

        $activeCampaigns = $partner->campaigns()
            ->active()
            ->select(['campaigns.id', 'campaigns.name', 'campaigns.partner_id'])
            ->selectSub(
                Checkout::query()
                    ->selectRaw('count(*)')
                    ->whereIn('status', ['paid', 'verified'])
                    ->where('amount', '>', 0)
                    ->whereExists(function (Builder $query): void {
                        $query->selectRaw('1')
                            ->from('registrations')
                            ->join('products', 'products.id', '=', 'registrations.product_id')
                            ->whereColumn('registrations.checkout_id', 'checkouts.id')
                            ->whereColumn('products.campaign_id', 'campaigns.id');
                    }),
                'paid_checkouts_count'
            )
            ->selectSub(
                Checkout::query()
                    ->selectRaw('coalesce(sum(amount), 0)')
                    ->whereIn('status', ['paid', 'verified'])
                    ->where('amount', '>', 0)
                    ->whereExists(function (Builder $query): void {
                        $query->selectRaw('1')
                            ->from('registrations')
                            ->join('products', 'products.id', '=', 'registrations.product_id')
                            ->whereColumn('registrations.checkout_id', 'checkouts.id')
                            ->whereColumn('products.campaign_id', 'campaigns.id');
                    }),
                'paid_amount_total'
            )
            ->orderBy('campaigns.name')
            ->get();

        $activeCampaignIds = $activeCampaigns->pluck('id');

        $campaignCheckouts = Registration::query()
            ->select('checkout_id')
            ->whereIn('product_id', Product::query()->select('id')->whereIn('campaign_id', $activeCampaignIds))
            ->distinct();

        $invoices = Invoice::query()
            ->select('invoices.id', 'invoices.checkout_id', 'invoices.created_at', 'invoices.number')
            ->joinSub($campaignCheckouts, 'campaign_checkouts', 'campaign_checkouts.checkout_id', '=', 'invoices.checkout_id')
            ->whereHas('checkout', fn (Builder $query) => $query->whereIn('status', ['paid', 'verified'])->where('amount', '>', 0))
            ->with([
                'checkout:id,user_id,amount,created_at,method,status',
                'checkout.user:id,name,last_name,email',
                'checkout.products:products.id,products.name,products.campaign_id',
            ])
            ->latest('invoices.created_at')
            ->limit(8)
            ->get();

        $activeProductsCount = $partner->products()->active()->count();

        return view('dashboard', [
            'campaigns' => $activeCampaigns,
            'invoices' => $invoices,
            'dashboardStats' => [
                'active_campaigns' => $activeCampaigns->count(),
                'active_products' => $activeProductsCount,
                'recent_payments' => $invoices->count(),
                'recent_revenue' => $this->formatCurrency(
                    $invoices->sum(static fn (Invoice $invoice): float => (float) $invoice->checkout->amount)
                ),
            ],
        ]);
    }

    private function formatCurrency(float|int $amount): string
    {
        return number_format((float) $amount, 2, ',', '.').' EUR';
    }
}
