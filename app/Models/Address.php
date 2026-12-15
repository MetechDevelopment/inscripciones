<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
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
    use HasFactory;
    use HasPublicId;
    use UsesTenantConnection;

    /**
     * Get the invoices for the address
     */
    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * Get the user that owns the address.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    protected function fullAddress(): Attribute
    {
        return Attribute::make(get: function (): string {
            return sprintf('%s, %s - %s (%s), %s', $this->street, $this->zip, $this->city, $this->state, $this->country);
        });
    }
}
