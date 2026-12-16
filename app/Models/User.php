<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Services\MailSafetyLimits;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;
use Throwable;

/**
 * @property string $public_id
 * @property int $auth_version
 * @property array<array-key, mixed>|null $data
 * @property-read string $full_name
 * @property-read string $full_name_uppercase
 */
#[Fillable([
    'name',
    'email',
    'password',
    'last_name',
    'tax_id',
    'phone',
    'company',
    'position',
    'role',
    'advertising',
    'data',
    'status',
])]
#[Hidden([
    'auth_version',
    'password',
    'remember_token',
    'email_verified_at',
    'created_at',
    'updated_at',
    'advertising',
])]
class User extends Authenticatable
{
    use HasApiTokens;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasPublicId;
    use Notifiable;
    use UsesTenantConnection;

    protected $attributes = ['auth_version' => 0];

    public function sendEmailVerificationNotification(): void
    {
        if ($this->hasVerifiedEmail()) {
            return;
        }

        try {
            $retryAfter = resolve(MailSafetyLimits::class)->verificationRetryAfter($this->email, (string) request()->ip());
        } catch (Throwable $throwable) {
            Log::error('Email verification blocked.', ['reason' => 'limit_storage_unavailable', 'exception' => $throwable::class]);

            throw ValidationException::withMessages(['email' => 'No se ha podido enviar el correo. Inténtalo más tarde.']);
        }

        if ($retryAfter > 0) {
            Log::notice('Email verification blocked.', ['reason' => 'recipient_or_ip_limit']);

            throw ValidationException::withMessages(['email' => 'Espera antes de solicitar otro correo de verificación.']);
        }

        parent::sendEmailVerificationNotification();
    }

    /**
     * Advance the version in the same SQL statement as the credential change.
     * Do not turn the model's loaded version into a newer authentication snapshot.
     */
    protected function getDirtyForUpdate(): array
    {
        $dirty = parent::getDirtyForUpdate();

        if (array_key_exists('password', $dirty) || array_key_exists('role', $dirty)) {
            $dirty['auth_version'] = $this->getConnection()->raw('auth_version + 1');
        }

        return $dirty;
    }

    /**
     * Get the addresses for the user
     *
     * @return HasMany<Address, $this>
     */
    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }

    /**
     * Get the checkouts for the user
     *
     * @return HasMany<Checkout, $this>
     */
    public function checkouts(): HasMany
    {
        return $this->hasMany(Checkout::class);
    }

    /**
     * Get all of the invoices for the user.
     *
     * @return HasManyThrough<Invoice, Checkout, $this>
     */
    public function invoices(): HasManyThrough
    {
        return $this->hasManyThrough(Invoice::class, Checkout::class);
    }

    /**
     * Get the registrations for the user.
     *
     * @return HasMany<Registration, $this>
     */
    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class);
    }

    /** @return Attribute<string, never> */
    protected function fullName(): Attribute
    {
        return Attribute::get(function (): string {
            return sprintf('%s %s', $this->name, $this->last_name);
        });
    }

    /** @return Attribute<string, never> */
    protected function fullNameUppercase(): Attribute
    {
        return Attribute::get(function (): string {
            return $this->name.' '.strtoupper($this->last_name);
        });
    }

    /**
     * The attributes that should be cast to native types.
     */
    protected function casts(): array
    {
        return [
            'auth_version' => 'integer',
            'email_verified_at' => 'datetime',
            'data' => 'array',
            'advertising' => 'boolean',
        ];
    }
}
