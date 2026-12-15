<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

#[Fillable([
    'code',
    'due_at',
    'value',
    'uses',
    'type',
    'automatic',
    'min_amount',
    'min_quantity',
    'cumulable',
])]
class Discount extends Model
{
    use HasFactory;
    use UsesTenantConnection;

    /**
     * Get the parent discountable model (campaign or product).
     */
    public function discountable()
    {
        return $this->morphTo();
    }

    /**
     * Get the deals for the discount.
     */
    public function deals()
    {
        return $this->hasMany(Deal::class);
    }

    public function applicable(Checkout $checkout): bool
    {
        if ($this->discountable_type === Campaign::class) {
            if ($checkout->campaign->id !== $this->discountable_id) {
                return false;
            }

            // Si hay min_amount > 0, vemos si la compra vale mas o igual que ese minimo
            if ($this->min_amount > 0 && $this->min_amount > $checkout->amount) {
                return false;
            }
        }

        if ($this->discountable_type === Product::class) {
            $productIds = $checkout->products->pluck('id')->toArray();
            if (! in_array($this->discountable_id, $productIds)) {
                return false;
            }

            // Si hay min_quantity > 0, vemos si se compra esa cantidad minima de productos
            if ($this->min_quantity > 0 && $this->min_quantity > $checkout->products()->where('products.id', $this->discountable_id)->count()) {
                return false;
            }
        }

        $dueAt = $this->due_at;
        if ($dueAt) {
            $dueAt = $dueAt instanceof CarbonInterface ? $dueAt : Date::parse((string) $dueAt);
        }

        if ($dueAt?->isPast()) {
            return false;
        }

        // Si hay uses > 0, en ese caso, si se ha aplicado
        if ($this->uses > 0 && $this->uses <= $this->deals()->count()) {
            return false;
        }

        // Si ya se ha aplicado el descuento
        return ! $this->deals()->where('deals.checkout_id', $checkout->id)->count();
    }

    public function amount(Checkout $checkout)
    {
        $amount = 0;

        if ($this->type === 'percentage') {
            if ($this->discountable_type === Campaign::class) {
                $initialAmount = $checkout->initialAmount();
            }

            if ($this->discountable_type === Product::class) {
                $initialAmount = $this->discountable->price;
                $initialAmount *= $checkout->productQuantity($this->discountable_id);
            }

            $amount = ($this->value / 100) * $initialAmount;
        }

        if ($this->type === 'fixed') {
            return $this->value;
        }

        return $amount;
    }

    public function apply(Checkout $checkout): Checkout
    {
        $discountAmount = $this->amount($checkout);

        if ($this->quantity === 100 && $this->type = 'percentage') {
            $checkout->apply('pay');

            $checkout->amount = 0;
        } else {
            $initialAmount = $checkout->initialAmount();

            $checkout->amount = $initialAmount - $discountAmount;
        }

        $checkout->save();

        $checkout->deals()->create([
            'discount_id' => $this->id,
            'amount' => $discountAmount,
        ]);

        return $checkout;
    }

    /**
     * The attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'due_at' => 'datetime:Y-m-d H:i:s',
        ];
    }
}
