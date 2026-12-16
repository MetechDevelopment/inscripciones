<?php

namespace App\Http\Controllers;

use App\Http\Requests\CheckoutBillingRequest;
use App\Models\Checkout;
use App\Models\Invoice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Session;
use Illuminate\View\View;

class CheckoutController extends Controller
{
    public function show(Checkout $checkout): View
    {
        if (in_array($checkout->status, ['paid', 'pending', 'verified'], true)) {
            return view('checkouts.status', ['checkout' => $checkout]);
        }

        abort_unless(in_array($checkout->status, ['accepted', 'processing'], true), 404);

        if ($checkout->status === 'processing') {
            $checkout = $checkout->regenerateId();
        }

        return view('checkouts.show', [
            'discount' => Session::has('discount'),
            'checkout' => $checkout,
            'addresses' => $checkout->user->addresses,
            'products' => $checkout->productsArray(),
        ]);
    }

    public function update(CheckoutBillingRequest $request, Checkout $checkout): RedirectResponse
    {
        abort_unless(in_array($checkout->status, ['accepted', 'processing'], true), 404);

        return $checkout->getConnection()->transaction(function () use ($request, $checkout): RedirectResponse {
            $address = $request->has('address_id')
                ? $checkout->user->addresses()->where('public_id', $request->validated('address_id'))->firstOrFail()
                : $checkout->user->addresses()->create($request->validated());

            $invoice = Invoice::query()->updateOrCreate(['checkout_id' => $checkout->id], [
                'address_id' => $address->id,
            ]);
            $checkout->invoice()->save($invoice);

            return to_route('checkouts.payment', ['checkout' => $checkout, 't' => $checkout->token]);
        });
    }

    public function payment(Checkout $checkout): View|RedirectResponse
    {
        abort_unless(in_array($checkout->status, ['accepted', 'processing'], true), 404);
        abort_unless($checkout->products()->exists(), 404);

        if ($checkout->amount > 0 && ! $checkout->hasBillingData()) {
            return to_route('checkouts', [
                'checkout' => $checkout,
                't' => $checkout->token,
            ])->withErrors([
                'billing' => 'Debes completar los datos de facturación antes de pagar.',
            ]);
        }

        // $form = $checkout->generatePaymentForm();

        if ($checkout->status === 'accepted') {
            $checkout->apply('process');
            $checkout->save();
        }

        return view('checkouts.payment', [
            'checkout' => $checkout,
            // 'form' => $form,
            'discount' => Session::has('discount'),
            'products' => $checkout->productsArray(),
        ]);
    }

    public function purchase(Checkout $checkout): ?RedirectResponse
    {
        abort_unless(in_array($checkout->status, ['accepted', 'processing'], true), 404);
        if ($checkout->amount > 0 && ! $checkout->hasBillingData()) {
            return to_route('checkouts', [
                'checkout' => $checkout,
                't' => $checkout->token,
            ])->withErrors([
                'billing' => 'Debes completar los datos de facturación antes de pagar.',
            ]);
        }

        $checkout->method = 'card';
        $checkout->save();

        $response = $checkout->gateway();

        $response->redirect();

        return null;
    }
}
