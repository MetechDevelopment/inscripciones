<?php

namespace App\Http\Controllers\Api;

use App\Events\CheckoutCreated as CheckoutCreatedEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\RegistrationRequest;
use App\Models\Checkout;
use App\Models\Product;
use App\Models\User;
use App\Notifications\CheckoutCreated;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class RegistrationController extends Controller
{
    public function store(RegistrationRequest $request): JsonResponse
    {
        return (new Checkout)->getConnection()->transaction(function () use ($request): JsonResponse {
            $user = $this->resolveUser($request);
            /** @var non-empty-array<array-key, int|string> $productIds */
            $productIds = $request->validated('products');
            $products = Product::query()->whereIn('id', $productIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $quantities = array_count_values($productIds);

            foreach ($products as $product) {
                $count = $user->registrations()->where('product_id', $product->id)->count();

                if ($product->max_quantity > 0 && $count + $quantities[$product->id] > $product->max_quantity) {
                    throw ValidationException::withMessages([
                        'products' => 'No se puede registrar dos veces al mismo evento.',
                    ]);
                }
            }

            $amount = 0;
            $firstAction = null;

            $checkout = Checkout::query()->create([
                'user_id' => $user->id,
                'product_id' => $productIds[array_key_first($productIds)],
                'method' => '',
                'amount' => $request->promo ? 0.00 : $amount,
                'token' => uniqid(),
            ]);

            foreach ($productIds as $productId) {
                $product = $products->get($productId);

                $amount += $product->price;

                $user->registrations()->create([
                    'product_id' => $productId,
                    'checkout_id' => $checkout->id,
                    'promo' => $request->promo,
                    'type' => $request->type ?? 'asistente',
                    'metadata' => $request->metadata ?? [],
                ]);

                if (! $firstAction) {
                    $firstAction = $product->first_action;
                }
            }

            $checkout->update([
                'amount' => $amount,
            ]);

            $checkout->applyAutomaticDiscount();

            $checkout = $checkout->fresh();

            if ($firstAction) {
                $checkout->apply($firstAction);
                $checkout->save();

                foreach ($productIds as $productId) {
                    $registration = $checkout->registrations()->where('product_id', $productId)->first();

                    if (! $registration->product->first_action) {
                        $registration->status = 'new';
                        $registration->save();
                    }
                }

            } else {
                $checkout->getConnection()->afterCommit(function () use ($checkout): void {
                    event(new CheckoutCreatedEvent($checkout));
                    $checkout->user->notify(new CheckoutCreated($checkout));
                });
            }

            return response()->json('OK');
        });
    }

    private function resolveUser(RegistrationRequest $request): User
    {
        $user = User::query()->firstOrCreate(['email' => $request->validated('email')], [
            'name' => $request->validated('name'),
            'last_name' => $request->validated('last_name'),
            'role' => 'customer',
            'password' => null,
        ]);

        $user = User::query()->lockForUpdate()->findOrFail($user->id);

        if ($user->role === 'staff') {
            return $user;
        }

        $profile = $request->safe()->only([
            'name', 'last_name', 'tax_id', 'phone', 'company', 'position', 'advertising',
        ]);

        if (isset($profile['tax_id'])) {
            $profile['tax_id'] = strtoupper($profile['tax_id']);
        }

        if (array_key_exists('advertising', $profile)) {
            $profile['advertising'] = (bool) $profile['advertising'];
        }

        $user->fill($profile);

        if (! empty($request->data)) {
            $currentData = is_array($user->data) ? $user->data : [];
            $user->data = array_values(array_unique(array_merge($currentData, $request->data), SORT_REGULAR));
        }

        $user->save();

        return $user;
    }
}
