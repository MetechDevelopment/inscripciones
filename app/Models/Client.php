<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

#[Fillable([
    'name',
    'slug',
])]
class Client extends Model
{
    use HasFactory;
    use UsesTenantConnection;

    /**
     * Get the campaigns for the partner.
     */
    public function partners()
    {
        return $this->hasMany(Partner::class);
    }
}
