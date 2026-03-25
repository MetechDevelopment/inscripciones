<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\RegistrationResource;
use App\Models\Checkout;
use App\Models\Registration;
use Illuminate\Http\Request;

class VerificationController extends Controller
{
    /**
     * Display the specified resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, string $uniqueId)
    {
        $request->validate([
            'product_id' => 'required_without:campaign_id|exists:products,id',
            'campaign_id' => 'required_without:product_id|exists:campaigns,id',
        ]);

        $checkout = Checkout::where('token', $uniqueId)
            ->first();

        try {
            $registration = $this->getFirstRegistration($request, $uniqueId, $checkout);
        } catch (\Throwable $th) {
            abort(422, 'Registro no existente: ' . $th->getMessage());
        }

        if (! $checkout) {
            $checkout = $registration->checkout;
        }

        $guardAgainstAlreadyVerified = $request->has('allow-duplicates') ? false : true;

        if ($request->campaign_id) {
            $this->verifyCheckoutRegistrations($checkout, $guardAgainstAlreadyVerified);
        } else {
            $this->verifyProductRegistration($registration, $guardAgainstAlreadyVerified);
        }

        if ($checkout) {
            $this->verifyCheckout($checkout);
        }

        return new RegistrationResource($registration);
    }

    private function getFirstRegistration(Request $request, string $uniqueId, ?Checkout $checkout = null)
    {
        if ($checkout) {
            return $checkout->registrations()
                ->with(['user', 'checkout'])
                ->where(function ($q) use ($request) {
                    if ($request->campaign_id) {
                        $q->whereHas('product', function ($q) use ($request) {
                            return $q->where('campaign_id', $request->campaign_id);
                        });
                    } else {
                        $q->where('product_id', $request->product_id);
                    }
                })
                ->firstOrFail();
        } else {
            return Registration::with(['user', 'checkout'])
                ->where('unique_id', $uniqueId)
                ->where(function ($q) use ($request) {
                    if ($request->campaign_id) {
                        $q->whereHas('product', function ($q) use ($request) {
                            return $q->where('campaign_id', $request->campaign_id);
                        });
                    } else {
                        $q->where('product_id', $request->product_id);
                    }
                })
                ->firstOrFail();
        }
    }

    private function verifyProductRegistration(Registration $registration, bool $guard = true)
    {
        if ($guard) {
            try {
                $registration->guardAgainstAlreadyVerifiedRegistration();
            } catch (\Throwable $th) {
                abort(422, $th->getMessage());
            }
        }

        $registration->status = 'verified';
        $registration->save();
    }

    private function verifyCheckoutRegistrations(Checkout $checkout, bool $guard = true)
    {
        if ($guard) {
            try {
                $checkout->guardAgainstAlreadyVerified();
            } catch (\Throwable $th) {
                abort(422, $th->getMessage());
            }
        }

        $registrations = $checkout->registrations
            ->where('status', 'paid');

        foreach ($registrations as $registration) {
            $registration->status = 'verified';
            $registration->save();
        }

    }

    private function verifyCheckout(Checkout $checkout)
    {
        $checkout->status = 'verified';
        $checkout->save();
    }
}
