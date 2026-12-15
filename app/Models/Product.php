<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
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
    use HasFactory;
    use HasPublicId;
    use UsesTenantConnection;

    /**
     * The "booted" method of the model.
     *
     * @return void
     */
    protected static function booted()
    {
        static::creating(function ($model): void {
            $model->price = $model->price ?: 0.00;
        });
    }

    /**
     * Get the product discounts
     *
     * @return MorphMany
     */
    public function discounts()
    {
        return $this->morphMany(Discount::class, 'discountable');
    }

    /**
     * Get the campaign that owns the product.
     *
     * @return BelongsTo
     */
    public function campaign()
    {
        return $this->belongsTo(Campaign::class);
    }

    /**
     * Get the checkouts for the product
     *
     * @return HasManyThrough
     */
    public function checkouts()
    {
        return $this->hasManyThrough(Checkout::class, Registration::class, 'product_id', 'id', 'id', 'checkout_id');
    }

    /**
     * The partners that belong to the product.
     *
     * @return HasOneThrough
     */
    public function partner()
    {
        return $this->hasOneThrough(Partner::class, Campaign::class, 'partner_id', 'id', 'campaign_id');
    }

    /**
     * Get the registrations for the product.
     *
     * @return HasMany
     */
    public function registrations()
    {
        return $this->hasMany(Registration::class);
    }

    /**
     * Scope a query to only include active products.
     *
     * @param  Builder<static>  $query
     * @return Builder
     */
    #[Scope]
    protected function active($query)
    {
        return $query->where('end_date', '>', Date::now());
    }

    protected function newRegistrationsCount(): Attribute
    {
        return Attribute::make(get: function ($value) {
            if ($value !== null) {
                return (int) $value;
            }

            return $this->registrations()
                ->where('registrations.status', 'new')
                ->count();
        });
    }

    protected function registrationsAcceptedCount(): Attribute
    {
        return Attribute::make(get: function ($value) {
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

    protected function registrationsVerifiedCount(): Attribute
    {
        return Attribute::make(get: function ($value) {
            if ($value !== null) {
                return (int) $value;
            }

            return $this->registrations()
                ->where('registrations.status', 'verified')
                ->count();
        });
    }

    protected function registrationsPendingCount(): Attribute
    {
        return Attribute::make(get: function ($value) {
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

    protected function registrationsPaidCount(): Attribute
    {
        return Attribute::make(get: function ($value) {
            if ($value !== null) {
                return (int) $value;
            }

            return $this->registrations()
                ->where('registrations.status', 'paid')
                ->count();
        });
    }

    protected function registrationsDeniedCount(): Attribute
    {
        return Attribute::make(get: function ($value) {
            if ($value !== null) {
                return (int) $value;
            }

            return $this->registrations()
                ->where('registrations.status', 'denied')
                ->count();
        });
    }

    protected function registrationsCancelledCount(): Attribute
    {
        return Attribute::make(get: function ($value) {
            if ($value !== null) {
                return (int) $value;
            }

            return $this->checkouts()
                ->where('checkouts.status', 'cancelled')
                ->count();
        });
    }

    protected function registrationsEntourageCount(): Attribute
    {
        return Attribute::make(get: function (): int {
            $count = 0;
            $registrations = $this->registrations()
                ->where('registrations.status', 'paid')
                ->get();
            foreach ($registrations as $registration) {
                if (! empty($registration->metadata['entourage'])) {
                    $count += count($registration->metadata['entourage']) + 1;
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
