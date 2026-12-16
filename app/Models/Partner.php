<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

#[Fillable([
    'name',
    'image',
    'merchant_code',
    'merchant_key',
    'corporation',
])]
class Partner extends Model
{
    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    use UsesTenantConnection;

    /**
     * Get the partner that owns the campaign.
     *
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * Get the campaigns for the partner.
     *
     * @return HasMany<Campaign, $this>
     */
    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    /**
     * The products that belong to the partner.
     *
     * @return HasManyThrough<Product, Campaign, $this>
     */
    public function products(): HasManyThrough
    {
        return $this->hasManyThrough(Product::class, Campaign::class, 'partner_id', 'campaign_id');
    }

    /**
     * Scope a query to only include active products.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    #[Scope]
    protected function current(Builder $query): Builder
    {
        $partner = request()->attributes->get('current_partner');

        if ($partner instanceof self) {
            return $query->whereKey($partner->getKey());
        }

        $host = str_replace('.test', '', request()->getHost());
        $hostNames = explode('.', $host);
        $domain = $hostNames[count($hostNames) - 2];

        return $query->where('slug', $domain);
    }
}
