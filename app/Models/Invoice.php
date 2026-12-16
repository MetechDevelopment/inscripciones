<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

/**
 * @property-read Address|null $address
 * @property-read Checkout $checkout
 */
#[Fillable([
    'checkout_id',
    'address_id',
    'to_bill',
])]
class Invoice extends Model
{
    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    use UsesTenantConnection;

    public const array PARTNERS_UE = [1, 2, 3, 4, 5];

    /** @return Builder<self> */
    public static function billingBatch(): Builder
    {
        return self::query()->whereNull('billed_at')->whereNull('number')->where('to_bill', true)
            ->whereHas('checkout.products.campaign', fn (\Illuminate\Contracts\Database\Query\Builder $query) => $query->whereIn('partner_id', self::PARTNERS_UE));
    }

    /**
     * Get the address that owns the invoice.
     *
     * @return BelongsTo<Address, $this>
     */
    public function address(): BelongsTo
    {
        return $this->belongsTo(Address::class);
    }

    /**
     * Get the checkout that owns the invoice.
     *
     * @return BelongsTo<Checkout, $this>
     */
    public function checkout(): BelongsTo
    {
        return $this->belongsTo(Checkout::class);
    }

    /**
     * The attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'billed_at' => 'datetime:Y-m-d H:i:s',
            'to_bill' => 'boolean',
        ];
    }
}
