<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Checkout;
use App\Models\RegistrationAcknowledgement;

class ClaimRegistrationAcknowledgement
{
    /** @return list<int> */
    public function claim(Checkout $checkout): array
    {
        $recipientHash = hash('sha256', strtolower(trim($checkout->user->email)));
        $productIds = $checkout->products()->distinct()->orderBy('products.id')->pluck('products.id');

        return $checkout->getConnection()->transaction(function () use ($recipientHash, $productIds): array {
            $claimed = [];

            foreach ($productIds as $productId) {
                $acknowledgement = RegistrationAcknowledgement::query()->createOrFirst([
                    'recipient_hash' => $recipientHash,
                    'product_id' => $productId,
                ], ['created_at' => now()]);

                if ($acknowledgement->wasRecentlyCreated) {
                    $claimed[] = (int) $productId;
                }
            }

            return $claimed;
        }, 3);
    }
}
