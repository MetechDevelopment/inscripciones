<?php

namespace App\Http\Controllers\Api;

use App\Events\CheckoutCreated as CheckoutCreatedEvent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\RegistrationRequest;
use App\Models\Campaign;
use App\Models\Checkout;
use App\Models\Product;
use App\Models\User;
use App\Notifications\CheckoutCreated;
use App\Services\RequestOrigin;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RegistrationController extends Controller
{
    public function store(RegistrationRequest $request): Response
    {
        return (new Checkout)->getConnection()->transaction(function () use ($request): Response {
            $campaign = Campaign::query()
                ->where('registration_token_hash', hash('sha256', $request->bearerToken() ?? ''))
                ->lockForUpdate()->first();
            abort_unless($campaign !== null, 401);

            $publicIds = array_map('strtolower', $request->validated('products'));
            $products = Product::query()->whereIn('public_id', $publicIds)->orderBy('id')->lockForUpdate()->get()->keyBy('public_id');
            $productIds = [];
            $now = now()->startOfSecond();
            foreach ($publicIds as $index => $publicId) {
                $product = $products->get($publicId);
                if ($product === null) {
                    throw ValidationException::withMessages(['products.'.$index => 'El producto seleccionado no existe.']);
                }
                if ($product->end_date->lt($now)) {
                    throw ValidationException::withMessages(['products.'.$index => 'No se puede registrar en un evento que ya ha finalizado.']);
                }

                $productIds[$index] = $product->id;
            }
            $products = $products->keyBy('id');

            $origin = RequestOrigin::fromUrl($request->header('Referer'));
            foreach ($products as $product) {
                abort_unless($product->campaign_id === $campaign->id, 403);
                abort_if(RequestOrigin::fromUrl($product->url) !== $origin, 403);
            }

            foreach ($productIds as $index => $productId) {
                if ($products->get($productId)->status !== 'active') {
                    throw ValidationException::withMessages([
                        'products.'.$index => 'Las inscripciones para este producto están desactivadas.',
                    ]);
                }
            }

            $user = $this->resolveUser($request);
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
                'method' => '',
                'amount' => $amount,
                'token' => Str::random(64),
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

                if (in_array($firstAction, [null, '', '0'], true)) {
                    $firstAction = $product->first_action;
                }
            }

            $checkout->update([
                'amount' => $amount,
            ]);

            $checkout->applyAutomaticDiscount();

            $checkout = $checkout->fresh();

            if (! in_array($firstAction, [null, '', '0'], true)) {
                $checkout->apply($firstAction);
                $checkout->save();

                foreach ($productIds as $productId) {
                    $registration = $checkout->registrations()->where('product_id', $productId)->first();

                    if (in_array($registration->product->first_action, [null, '', '0'], true)) {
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

            return response()->noContent(200);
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

        if ($request->data !== null && $request->data !== []) {
            $currentData = is_array($user->data) ? $user->data : [];
            $user->data = array_values(array_unique(array_merge($currentData, $request->data), SORT_REGULAR));
        }

        $user->save();

        return $user;
    }
}
