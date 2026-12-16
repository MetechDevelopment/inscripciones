<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

/** @property string $public_id */
#[Fillable([
    'name',
    'tax_type',
    'tax_id',
    'street',
    'street_number',
    'zip',
    'city',
    'country',
    'state',
    'ofcont',
    'gestor',
    'untram',
])]
class Address extends Model
{
    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    use HasPublicId;
    use UsesTenantConnection;

    /**
     * Get the invoices for the address
     *
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * Get the user that owns the address.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return Attribute<string, never> */
    protected function fullAddress(): Attribute
    {
        return Attribute::get(function (): string {
            return sprintf('%s, %s - %s (%s), %s', $this->street, $this->zip, $this->city, $this->state, $this->country);
        });
    }
}
