<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Http\Request;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;
use Spatie\Multitenancy\Models\Tenant;
use Spatie\OneTimePasswords\Models\OneTimePassword;

#[Hidden(['password', 'origin_properties'])]
#[Table(name: 'one_time_passwords')]
class InternalOneTimePassword extends OneTimePassword
{
    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    use UsesTenantConnection;

    public ?string $plainTextPassword = null;

    protected function casts(): array
    {
        return [
            'origin_properties' => 'array',
            'expires_at' => 'datetime',
            'last_sent_at' => 'datetime',
            'attempts' => 'integer',
            'sends' => 'integer',
        ];
    }

    /** @return array{tenant: string, origin: string, session: string, email: string, version: int} */
    public static function context(Request $request, User $user): array
    {
        return [
            'tenant' => (string) Tenant::current()?->getKey(),
            'origin' => $request->getSchemeAndHttpHost(),
            'session' => hash('sha256', $request->session()->getId()),
            'email' => $user->email,
            'version' => $user->auth_version,
        ];
    }

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        return static::query()->where('last_sent_at', '<', now()->subDay());
    }
}
