<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

#[Fillable(['recipient_hash', 'product_id', 'created_at'])]
#[WithoutTimestamps]
class RegistrationAcknowledgement extends Model
{
    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    use UsesTenantConnection;
}
