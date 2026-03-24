<?php

namespace App\Services;

use App\Models\Checkout;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class OnsiteRegistrationService
{
    public function __construct(private DatabaseManager $db) {}

    public function create(User $user, array $productIds, array $metadata = [], string $type = 'asistente'): Collection
    {
        $products = Product::query()
            ->whereIn('id', $productIds)
            ->get()
            ->keyBy('id');

        $paidProducts = $products->filter(fn(Product $product) => (float) $product->price > 0);

        if ($paidProducts->isNotEmpty()) {
            throw ValidationException::withMessages([
                'products' => ['Trackit onsite registration only supports free products.'],
            ]);
        }

        $checkout = Checkout::create([
            'user_id' => $user->id,
            'amount' => 0,
            'token' => uniqid(),
            'status' => 'paid',
        ]);

        return $this->db->transaction(function () use ($user, $productIds, $metadata, $type, $products, $checkout) {
            return collect($productIds)->map(function (int $productId) use ($user, $metadata, $type, $products, $checkout) {
                $product = $products->get($productId);

                if (! $product) {
                    throw ValidationException::withMessages([
                        'products' => ["Product {$productId} does not exist."],
                    ]);
                }

                $registration = $user->registrations()->create([
                    'product_id' => $product->id,
                    'metadata' => $metadata,
                    'type' => $type,
                    'status' => 'paid',
                    'checkout_id' => $checkout->id,
                ]);

                return $registration->load(['user', 'product']);
            });
        });
    }
}
