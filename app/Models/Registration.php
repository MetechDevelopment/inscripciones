<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Exception;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

/**
 * @property string $public_id
 * @property-read Campaign $campaign
 * @property-read Checkout|null $checkout
 * @property-read Product $product
 * @property-read User $user
 */
#[Fillable([
    'user_id',
    'product_id',
    'checkout_id',
    'unique_id',
    'metadata',
    'status',
    'promo',
    'asigned',
    'type',
])]
#[Hidden([
    'created_at',
    'updated_at',
    'asigned',
    'checkout_id',
    'promo',
    'campaign_id',
])]
class Registration extends Model
{
    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    use HasPublicId;
    use UsesTenantConnection;

    /**
     * The "booted" method of the model.
     */
    protected static function booted(): void
    {
        static::creating(function (Registration $model): void {
            $model->unique_id = Str::random(64);
        });
    }

    /**
     * Get the campaing tha owns the registration.
     *
     * @return Attribute<Campaign, never>
     */
    protected function campaign(): Attribute
    {
        return Attribute::get(function () {
            return Campaign::query()->findOrFail($this->product->campaign_id);
        });
    }

    /**
     * Get the checkout associated with the registration.
     *
     * @return BelongsTo<Checkout, $this>
     */
    public function checkout(): BelongsTo
    {
        return $this->belongsTo(Checkout::class);
    }

    /**
     * Get the product that owns the registration.
     *
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Get the user that owns the registration.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    private function changeStatus(string $status): static
    {
        $this->status = $status;
        $this->save();

        return $this;
    }

    public function accept(): static
    {
        $this->changeStatus('accepted');

        return $this;
    }

    public function invite(): static
    {
        $this->changeStatus('paid');

        return $this;
    }

    public function cancel(): static
    {
        $this->changeStatus('cancelled');

        return $this;
    }

    public function pay(): static
    {
        $this->changeStatus('paid');

        return $this;
    }

    public function hang(): static
    {
        $this->changeStatus('pending');

        return $this;
    }

    public function deny(): static
    {
        $this->changeStatus('denied');

        return $this;
    }

    public function verify(): static
    {
        $this->changeStatus('verified');

        return $this;
    }

    /**
     * Check if the registration has benn verified recently, we gave it a 60 seconds margin in case of accidental double validation
     */
    public function guardAgainstAlreadyVerifiedRegistration(): void
    {
        throw_if($this->status === 'verified', Exception::class, 'Acceso realizado anteriormente');
    }

    /**
     * The attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'asigned' => 'boolean',
        ];
    }
}
