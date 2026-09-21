<?php

namespace App\Http\Controllers;

use App\Models\Checkout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class TpvController extends Controller
{
    public function notify(Checkout $checkout)
    {
        $response = $checkout->gatewayResponse();

        Log::debug($response->isSuccessful());
        Log::debug($response->getMessage());

        if ($response->isSuccessful()) {
            if ($checkout->amount > 0 && ! $checkout->hasBillingData()) {
                Log::warning('TPV payment ignored because billing data is missing.', [
                    'checkout_id' => $checkout->id,
                ]);

                return response()->noContent();
            }

            $checkout->apply('pay');
            $checkout->save();
        } else {
            Log::debug($response->getMessage());
            $checkout->tpv = $response->getMessage();
            $checkout->save();

            $checkout->regenerateId();
        }
    }

    public function return(Request $request, Checkout $checkout)
    {
        $template = 'payments.success';

        if ($request->method && $request->method === 'transfer') {
            $checkout->apply('hang');
        } else {
            if ($checkout->status != 'paid') {
                $template = 'payments.error';

                $checkout = Checkout::where('user_id', $checkout->user_id)
                    ->where('status', '!=', 'disabled')
                    ->where('token', $checkout->token)
                    ->first();
            }
        }

        return view($template, [
            'checkout' => $checkout,
            'products' => $checkout->productsArray(),
        ]);
    }
}
