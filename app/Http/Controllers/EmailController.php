<?php

namespace App\Http\Controllers;

use App\Models\Checkout;
use App\Models\Product;
use App\Notifications\CheckoutClaim;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;

class EmailController extends Controller
{
    public function claim(Product $product): RedirectResponse
    {
        $checkouts = $product->checkouts()
            ->where(function (Builder $q): void {
                $q->where('checkouts.status', 'accepted')
                    ->orWhere('checkouts.status', 'pending');
                /* ->orWhere('checkouts.status', 'processing'); */
            })
            ->distinct()
            ->get();

        foreach ($checkouts as $checkout) {
            /** @var Checkout $checkout */
            /* $checkout->resendLastEmail(); */
            $notification = new CheckoutClaim($checkout);

            $checkout->user->notify($notification);
        }

        return to_route('products.show', [
            'product' => $product,
        ]);
    }
}
