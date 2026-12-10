<?php

namespace App\Http\Controllers\Api;

use App\Events\CheckoutCreated as CheckoutCreatedEvent;
use App\Http\Controllers\Controller;
use App\Models\Checkout;
use App\Models\Product;
use App\Models\User;
use App\Notifications\CheckoutCreated;
use App\Rules\MaxRegistrations;
use App\Rules\ProductNotEnded;
use Illuminate\Http\Request;

class RegistrationController extends Controller
{
    /**
     * Store a newly created resource in storage.
     *
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'products' => ['required', 'array'],
            'products.*' => [
                'required',
                'exists:products,id',
                new ProductNotEnded,
                new MaxRegistrations($request),
            ],
            'promo' => 'nullable|string',
        ]);

        $response = [];
        $amount = 0;
        $firstAction = null;

        $checkout = Checkout::create([
            'user_id' => $request->user_id,
            'amount' => $request->promo ? 0.00 : $amount,
            'token' => uniqid(),
        ]);

        foreach ($request->products as $productId) {
            $product = Product::find($productId);
            $user = User::find($request->user_id);

            $amount = $amount + $product->price;

            $registration = $user->registrations()->create([
                'product_id' => $productId,
                'checkout_id' => $checkout->id,
                'promo' => $request->promo,
                'type' => $request->type ?? 'asistente',
                'metadata' => $request->metadata ?? [],
            ]);

            if (! $firstAction) {
                $firstAction = $registration->product->first_action;
            }

            $response['registrations'][] = $registration;
        }

        $checkout->update([
            'amount' => $amount,
        ]);

        $checkout->applyAutomaticDiscount();

        $checkout = $checkout->fresh();

        if ($firstAction) {
            $checkout->apply($firstAction);
            $checkout->save();

            foreach ($request->products as $productId) {
                $registration = $checkout->registrations()->where('product_id', $productId)->first();

                if (! $registration->product->first_action) {
                    $registration->status = 'new';
                    $registration->save();
                }
            }

        } else {
            CheckoutCreatedEvent::dispatch($checkout);

            $checkout->user->notify(new CheckoutCreated($checkout));
        }

        $response['checkout'] = $checkout;

        return response()->json($response);
    }
}
