<?php

namespace App\Http\Controllers\Api;

use App\Events\CheckoutCreated as CheckoutCreatedEvent;
use App\Http\Controllers\Controller;
use App\Http\Resources\RegistrationCollection;
use App\Models\Campaign;
use App\Models\Checkout;
use App\Models\Product;
use App\Models\Registration;
use App\Models\User;
use App\Notifications\CheckoutCreated;
use App\Rules\MaxRegistrations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RegistrationController extends Controller
{
    /**
     * Display the specified resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function show(Request $request, Product $product)
    {
        $search = $request->q ?? '';

        $registrations = $product->registrations()
            ->with('user')
            ->whereIn('status', ['paid', 'verified'])
            ->whereHas('user', function (Builder $query) use ($search) {
                $query->where(DB::raw("CONCAT(`name`, ' ', `last_name`)"), 'LIKE', '%'.$search.'%');
            })
            ->get();

        return new RegistrationCollection($registrations);
    }

    /**
     * Display the specified resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function campaign(Request $request, Campaign $campaign)
    {
        $request->validate([
            'mode' => 'required|in:online,presencial',
        ]);

        $registrations = Registration::with('user', 'product')
            ->whereIn('status', ['paid', 'verified'])
            ->where(function ($q) use ($campaign, $request) {
                $q->whereHas('product', function ($q) use ($campaign, $request) {
                    return $q->where('campaign_id', $campaign->id)
                        ->where('mode', $request->mode);
                });
            })
            ->groupBy('registrations.user_id')
            ->get();

        return new RegistrationCollection($registrations);
    }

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
