<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

/**
 * @property-read Checkout $checkout
 * @property-read Discount $discount
 */
#[Fillable(['checkout_id', 'discount_id', 'amount'])]
class Deal extends Model
{
    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    use UsesTenantConnection;

    /**
     * Get the checkout associated with the deal.
     *
     * @return BelongsTo<Checkout, $this>
     */
    public function checkout(): BelongsTo
    {
        return $this->belongsTo(Checkout::class);
    }

    /**
     * Get the discount associated with the deal.
     *
     * @return BelongsTo<Discount, $this>
     */
    public function discount(): BelongsTo
    {
        return $this->belongsTo(Discount::class);
    }
}
