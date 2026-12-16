<?php

namespace App\Http\Controllers;

use App\Models\Checkout;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Omnipay\Common\Exception\InvalidResponseException;

class TpvController extends Controller
{
    public function notify(Request $request, Checkout $checkout): Response
    {
        if (! $this->isRedsysCallback($request)) {
            Log::warning('TPV notify ignored: invalid payload.', [
                'checkout_id' => $checkout->id,
                'ip' => $request->ip(),
            ]);

            return response()->noContent();
        }

        // Idempotency for duplicate callbacks after successful payment.
        if (in_array($checkout->status, ['paid', 'verified'], true)) {
            return response()->noContent();
        }

        try {
            $response = $checkout->gatewayResponse();
        } catch (InvalidResponseException) {
            Log::warning('TPV notify ignored: invalid signature or mismatched checkout.', ['checkout_id' => $checkout->id]);

            return response()->noContent();
        }

        Log::debug('TPV notify processed.', [
            'checkout_id' => $checkout->id,
            'successful' => $response->isSuccessful(),
            'message' => $response->getMessage(),
        ]);

        if ($response->isSuccessful()) {
            if ($checkout->amount > 0 && ! $checkout->hasBillingData()) {
                Log::warning('TPV payment ignored because billing data is missing.', [
                    'checkout_id' => $checkout->id,
                ]);

                return response()->noContent();
            }

            if ($checkout->canApply('pay')) {
                $checkout->apply('pay');
            }
        } else {
            Log::debug($response->getMessage());
        }

        $checkout->tpv = $response->getMessage();
        $checkout->save();

        // Keep current business rule: generate a new payment id after real TPV failure.
        if ($checkout->status === 'processing') {
            $checkout->regenerateId();
        }

        return response()->noContent();
    }

    public function return(Request $request, Checkout $checkout): Factory|View
    {
        $template = 'payments.success';

        if ($request->query('method') === 'transfer') {
            if ($checkout->canApply('hang')) {
                $checkout->apply('hang');
                $checkout->save();
            }
        } elseif ($checkout->status !== 'paid') {
            $template = 'payments.error';
        }

        return view($template, [
            'checkout' => $checkout,
            'products' => $checkout->productsArray(),
        ]);
    }

    private function isRedsysCallback(Request $request): bool
    {
        return $request->filled('Ds_MerchantParameters')
            && $request->filled('Ds_Signature')
            && $request->filled('Ds_SignatureVersion');
    }
}
