<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

/**
 * @property string $public_id
 * @property Carbon $start_date
 * @property Carbon $end_date
 * @property string|null $url
 * @property-read int $new_registrations_count
 * @property-read int $registrations_accepted_count
 * @property-read int $registrations_verified_count
 * @property-read int $registrations_pending_count
 * @property-read int $registrations_paid_count
 * @property-read int $registrations_denied_count
 * @property-read int $registrations_cancelled_count
 * @property-read int $registrations_entourage_count
 */
#[Fillable([
    'product_id',
    'name',
    'status',
    'url',
    'description',
    'price',
    'mode',
    'place',
    'start_date',
    'end_date',
    'campaign_id',
    'first_action',
    'max_quantity',
])]
#[Hidden([
    'image',
    'remember_token',
    'created_at',
    'updated_at',
    'max_quantity',
    'first_action',
])]
class Product extends Model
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
        static::creating(function (Product $model): void {
            $price = $model->price;
            $model->price = in_array($price, [null, false, 0, 0.0, '', '0'], true) ? 0.00 : $price;
        });
    }

    /**
     * Get the product discounts
     *
     * @return MorphMany<Discount, $this>
     */
    public function discounts(): MorphMany
    {
        return $this->morphMany(Discount::class, 'discountable');
    }

    /**
     * Get the campaign that owns the product.
     *
     * @return BelongsTo<Campaign, $this>
     */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    /**
     * Get the checkouts for the product
     *
     * @return HasManyThrough<Checkout, Registration, $this>
     */
    public function checkouts(): HasManyThrough
    {
        return $this->hasManyThrough(Checkout::class, Registration::class, 'product_id', 'id', 'id', 'checkout_id');
    }

    /**
     * The partners that belong to the product.
     *
     * @return HasOneThrough<Partner, Campaign, $this>
     */
    public function partner(): HasOneThrough
    {
        return $this->hasOneThrough(Partner::class, Campaign::class, 'partner_id', 'id', 'campaign_id');
    }

    /**
     * Get the registrations for the product.
     *
     * @return HasMany<Registration, $this>
     */
    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class);
    }

    /**
     * Scope a query to only include active products.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->where('end_date', '>', Date::now());
    }

    /** @return Attribute<int, never> */
    protected function newRegistrationsCount(): Attribute
    {
        return Attribute::get(function (mixed $value): int {
            if ($value !== null) {
                return (int) $value;
            }

            return $this->registrations()
                ->where('registrations.status', 'new')
                ->count();
        });
    }

    /** @return Attribute<int, never> */
    protected function registrationsAcceptedCount(): Attribute
    {
        return Attribute::get(function (mixed $value): int {
            if ($value !== null) {
                return (int) $value;
            }

            return $this->registrations()
                ->where('registrations.status', '!=', 'new')
                ->where('registrations.status', '!=', 'cancelled')
                ->where('registrations.status', '!=', 'denied')
                ->count();
        });
    }

    /** @return Attribute<int, never> */
    protected function registrationsVerifiedCount(): Attribute
    {
        return Attribute::get(function (mixed $value): int {
            if ($value !== null) {
                return (int) $value;
            }

            return $this->registrations()
                ->where('registrations.status', 'verified')
                ->count();
        });
    }

    /** @return Attribute<int, never> */
    protected function registrationsPendingCount(): Attribute
    {
        return Attribute::get(function (mixed $value): int {
            if ($value !== null) {
                return (int) $value;
            }

            return $this->registrations()
                ->where(function (\Illuminate\Contracts\Database\Query\Builder $q): void {
                    $q->where('registrations.status', 'accepted');
                    $q->orWhere('registrations.status', 'pending');
                })
                ->count();
        });
    }

    /** @return Attribute<int, never> */
    protected function registrationsPaidCount(): Attribute
    {
        return Attribute::get(function (mixed $value): int {
            if ($value !== null) {
                return (int) $value;
            }

            return $this->registrations()
                ->where('registrations.status', 'paid')
                ->count();
        });
    }

    /** @return Attribute<int, never> */
    protected function registrationsDeniedCount(): Attribute
    {
        return Attribute::get(function (mixed $value): int {
            if ($value !== null) {
                return (int) $value;
            }

            return $this->registrations()
                ->where('registrations.status', 'denied')
                ->count();
        });
    }

    /** @return Attribute<int, never> */
    protected function registrationsCancelledCount(): Attribute
    {
        return Attribute::get(function (mixed $value): int {
            if ($value !== null) {
                return (int) $value;
            }

            return $this->checkouts()
                ->where('checkouts.status', 'cancelled')
                ->count();
        });
    }

    /** @return Attribute<int, never> */
    protected function registrationsEntourageCount(): Attribute
    {
        return Attribute::get(function (): int {
            $count = 0;
            $registrations = $this->registrations()
                ->where('registrations.status', 'paid')
                ->get();
            foreach ($registrations as $registration) {
                $entourage = $registration->metadata['entourage'] ?? null;
                if (! in_array($entourage, [null, [], false, '', '0', 0, 0.0], true)) {
                    $count += count($entourage) + 1;
                } else {
                    $count += 1;
                }
            }

            return $count;
        });
    }

    protected function casts(): array
    {
        return [
            'start_date' => 'datetime:Y-m-d H:i:s',
            'end_date' => 'datetime:Y-m-d H:i:s',
        ];
    }
}
