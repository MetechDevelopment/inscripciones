<?php

declare(strict_types=1);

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
use Illuminate\Support\Str;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

/**
 * @property string $public_id
 * @property string|null $registration_token_hash
 * @property-read int $checkouts_count
 * @property-read float|int|numeric-string $amount
 * @property-read Partner $partner
 */
#[Fillable([
    'name',
    'folder',
    'image',
    'partner_id',
    'mailer',
    'from_address',
    'from_name',
    'url',
    'short_name',
    'conditions',
    'legal',
])]
#[Hidden([
    'registration_token_hash',
    'folder',
    'mailer',
    'from_address',
    'from_name',
    'short_name',
    'created_at',
    'updated_at',
])]
class Campaign extends Model
{
    use HasFactory;
    use HasPublicId;
    use UsesTenantConnection;

    public ?string $plainTextRegistrationToken = null;

    protected static function booted(): void
    {
        static::creating(function (Campaign $campaign): void {
            $campaign->generateRegistrationToken();
        });
    }

    public function generateRegistrationToken(): string
    {
        $this->plainTextRegistrationToken = Str::random(64);
        $this->registration_token_hash = hash('sha256', $this->plainTextRegistrationToken);

        return $this->plainTextRegistrationToken;
    }

    /**
     * Get the campaign discount
     */
    public function discounts()
    {
        return $this->morphMany(Discount::class, 'discountable');
    }

    /**
     * Get the partner that owns the campaign.
     *
     * @return BelongsTo<Partner, $this>
     */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /**
     * Get the products for the campaign.
     *
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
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
        return $query->whereHas('products', function (\Illuminate\Contracts\Database\Query\Builder $query): void {
            $query->where('end_date', '>', now());
        });
    }

    protected function checkoutsCount(): Attribute
    {
        return Attribute::make(get: function () {
            return Checkout::query()->whereHas('products', function (\Illuminate\Contracts\Database\Query\Builder $query): void {
                $query->where('campaign_id', $this->id);
            })
                ->whereIn('status', ['paid', 'verified'])
                ->where('amount', '>', 0)
                ->count();
        });
    }

    protected function amount(): Attribute
    {
        return Attribute::make(get: function () {
            return Checkout::query()->whereHas('products', function (\Illuminate\Contracts\Database\Query\Builder $query): void {
                $query->where('campaign_id', $this->id);
            })
                ->whereIn('status', ['paid', 'verified'])
                ->sum('amount');
        });
    }
}
