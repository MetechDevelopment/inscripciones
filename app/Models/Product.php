<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

class Product extends Model
{
    use HasFactory;
    use UsesTenantConnection;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'product_id',
        'name',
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
    ];

    protected $casts = [
        'start_date' => 'datetime:Y-m-d H:i:s',
        'end_date' => 'datetime:Y-m-d H:i:s',
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        'image',
        'remember_token',
        'created_at',
        'updated_at',
        'max_quantity',
        'first_action',
    ];

    /**
     * The "booted" method of the model.
     *
     * @return void
     */
    protected static function booted()
    {
        static::creating(function ($model) {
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
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeActive($query)
    {
        return $query->where('end_date', '>', Carbon::now())
            ->where('status', 'active');
    }

    /**
     * Get the registrations count.
     *
     * @param  string  $value
     * @return string
     */
    public function getNewRegistrationsCountAttribute($value)
    {
        return $this->registrations()
            ->where('registrations.status', 'new')
            ->count();
    }

    /**
     * Get the registrations accepted count.
     *
     * @return string
     */
    public function getRegistrationsAcceptedCountAttribute()
    {
        return $this->registrations()
            ->where('registrations.status', '!=', 'new')
            ->where('registrations.status', '!=', 'cancelled')
            ->where('registrations.status', '!=', 'denied')
            ->count();
    }

    /**
     * Get the registrations accepted count.
     *
     * @return string
     */
    public function getRegistrationsVerifiedCountAttribute()
    {
        return $this->registrations()
            ->where('registrations.status', 'verified')
            ->count();
    }

    /**
     * Get the registrations not paid count.
     *
     * @return string
     */
    public function getRegistrationsPendingCountAttribute()
    {
        return $this->registrations()
            ->where(function ($q) {
                $q->where('registrations.status', 'accepted');
                $q->orWhere('registrations.status', 'pending');
            })
            ->count();
    }

    /**
     * Get paid registrations paid count.
     *
     * @param  string  $value
     * @return string
     */
    public function getRegistrationsPaidCountAttribute()
    {
        return $this->registrations()
            ->where('registrations.status', 'paid')
            ->count();
    }

    /**
     * Get the registrations count.
     *
     * @return string
     */
    public function getRegistrationsDeniedCountAttribute()
    {
        return $this->registrations()
            ->where('registrations.status', 'denied')
            ->count();
    }

    /**
     * Get the registrations count.
     *
     * @return string
     */
    public function getRegistrationsCancelledCountAttribute()
    {
        return $this->checkouts()
            ->where('checkouts.status', 'cancelled')
            ->count();
    }

    /**
     * Get the registrations count.
     *
     * @return string
     */
    public function getRegistrationsEntourageCountAttribute()
    {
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
    }
}
