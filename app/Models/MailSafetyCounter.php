<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Spatie\Multitenancy\Models\Concerns\UsesLandlordConnection;

#[Fillable(['key', 'hits', 'expires_at', 'blocked_until', 'alert_level'])]
#[WithoutIncrementing]
#[WithoutTimestamps]
class MailSafetyCounter extends Model
{
    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    use UsesLandlordConnection;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    /** @return array{expires_at: 'datetime', blocked_until: 'datetime', hits: 'integer', alert_level: 'integer'} */
    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'blocked_until' => 'datetime', 'hits' => 'integer', 'alert_level' => 'integer'];
    }
}
