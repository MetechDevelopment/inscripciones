<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Notifications\CheckoutClaim;

class EmailController extends Controller
{
    public function claim(Product $product)
    {
        $checkouts = $product->checkouts()
            ->where(function ($q) {
                $q->where('checkouts.status', 'accepted');
                /*->orWhere('checkouts.status', 'pending')*/
                /*->orWhere('checkouts.status', 'processing');*/
            })
            ->distinct()
            ->get();

        foreach ($checkouts as $checkout) {
            /*$checkout->resendLastEmail();*/
            $notification = new CheckoutClaim($checkout);

            $checkout->user->notify($notification);
        }

        return redirect()->route('products.show', [
            'product' => $product,
        ]);
    }
}
