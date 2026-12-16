<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\VerificationRequest;
use App\Models\Campaign;
use App\Models\Checkout;
use App\Models\Product;
use App\Models\Registration;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class VerificationController extends Controller
{
    public function update(VerificationRequest $request, string $uniqueId): JsonResponse
    {
        return (new Registration)->getConnection()->transaction(function () use ($request, $uniqueId): JsonResponse {
            $checkout = Checkout::query()->where('token', $uniqueId)->lockForUpdate()->first();
            $query = Registration::query();

            if ($checkout !== null) {
                $query->where('checkout_id', $checkout->id);
            } else {
                $query->where('unique_id', $uniqueId);
            }

            $this->scopeToTarget($query, $request);
            $registration = $query->first();

            if ($registration === null) {
                throw ValidationException::withMessages(['unique_id' => 'Registro no existente.']);
            }

            if ($checkout === null && $registration->checkout_id !== null) {
                $checkout = Checkout::query()->whereKey($registration->checkout_id)->lockForUpdate()->first();
            }

            if ($request->filled('campaign_id')) {
                $registrations = Registration::query();
                if ($registration->checkout_id !== null) {
                    $registrations->where('checkout_id', $registration->checkout_id);
                } else {
                    $registrations->whereKey($registration->id);
                }
                $this->scopeToTarget($registrations, $request);
                $targets = $registrations->whereIn('status', ['paid', 'verified'])->lockForUpdate()->get();

                if ($targets->isEmpty()) {
                    throw ValidationException::withMessages(['unique_id' => 'No hay inscripciones completadas para esta campaña.']);
                }

                if (! $request->boolean('allow-duplicates') && $targets->every(fn (Registration $target): bool => $target->status === 'verified')) {
                    throw ValidationException::withMessages(['unique_id' => 'Acceso realizado anteriormente']);
                }

                foreach ($targets as $target) {
                    if ($target->status === 'paid') {
                        $target->update(['status' => 'verified']);
                    }
                }
            } else {
                $registration = Registration::query()->whereKey($registration->id)->lockForUpdate()->firstOrFail();

                if (! $request->boolean('allow-duplicates') && $registration->status === 'verified') {
                    throw ValidationException::withMessages(['unique_id' => 'Acceso realizado anteriormente']);
                }

                $registration->update(['status' => 'verified']);
            }

            if ($checkout !== null && $checkout->registrations()->where('status', '!=', 'verified')->lockForUpdate()->first() === null) {
                $checkout->update(['status' => 'verified']);
            }

            return response()->json('OK');
        });
    }

    /** @param Builder<Registration> $query */
    private function scopeToTarget(Builder $query, VerificationRequest $request): void
    {
        if ($request->filled('campaign_id')) {
            $campaign = Campaign::query()->select('id')->where('public_id', $request->validated('campaign_id'));
            $query->whereHas('product', function (Builder $products) use ($campaign): void {
                $products->where('campaign_id', $campaign);
            });
        } else {
            $product = Product::query()->select('id')->where('public_id', $request->validated('product_id'));
            $query->where('product_id', $product);
        }
    }
}
