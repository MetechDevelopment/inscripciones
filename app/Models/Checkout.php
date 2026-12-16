<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Notifications\CheckoutAccepted as CheckoutAcceptedNotification;
use App\Notifications\CheckoutCancelled as CheckoutCancelledNotification;
use App\Notifications\CheckoutCreated as CheckoutCreatedNotification;
use App\Notifications\CheckoutDenied as CheckoutDeniedNotification;
use App\Notifications\CheckoutPaid as CheckoutPaidNotification;
use App\Notifications\CheckoutPending as CheckoutPendingNotification;
use BadMethodCallException;
use Exception;
use Iben\Statable\Statable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;
use Omnipay\Common\Exception\InvalidResponseException;
use Omnipay\Common\Message\RedirectResponseInterface;
use Omnipay\Common\Message\ResponseInterface;
use Omnipay\Omnipay;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

/**
 * @property string $public_id
 * @property-read Campaign|null $campaign
 * @property-read User $user
 * @property-read Invoice|null $invoice
 * @property-read Collection<int, Deal> $deals
 */
#[Fillable([
    'product_id',
    'user_id',
    'amount',
    'paid_at',
    'token',
    'method',
    'status',
    'quantity',
    'tpv',
])]
class Checkout extends Model
{
    /** @use HasFactory<Factory<static>> */
    use HasFactory;

    use HasPublicId;
    use Statable;
    use UsesTenantConnection;

    public const int PREMIOSMESA_ID = 16;

    protected static function booted(): void
    {
        static::creating(function (Checkout $checkout): void {
            $token = $checkout->token;
            $checkout->token = in_array($token, [null, false, 0, 0.0, '', '0'], true) ? Str::random(64) : $token;
        });
    }

    /**
     * Get the invoice associated with the checkout.
     *
     * @return HasOne<Invoice, $this>
     */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    public function hasBillingData(): bool
    {
        return $this->invoice?->address !== null;
    }

    /**
     * Get the deal associated with the checkout.
     *
     * @return HasMany<Deal, $this>
     */
    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    protected function getGraph(): string
    {
        return 'checkout'; // the SM config to use
    }

    /**
     * Get the campaing tha owns the checkout.
     *
     * @return Attribute<Campaign|null, never>
     */
    protected function campaign(): Attribute
    {
        return Attribute::get(function (): ?Campaign {
            $product = $this->relationLoaded('products')
                ? $this->products->first()
                : $this->products()->first();

            if ($product === null && ! in_array($this->product_id, [null, false, 0, 0.0, '', '0'], true)) {
                $product = Product::query()->whereKey($this->product_id)->first();
            }

            return $product !== null
                ? Campaign::query()->whereKey($product->campaign_id)->first()
                : null;
        });
    }

    /**
     * Get the products associated to the checkout.
     *
     * @return HasManyThrough<Product, Registration, $this>
     */
    public function products(): HasManyThrough
    {
        return $this->hasManyThrough(Product::class, Registration::class, 'checkout_id', 'id', 'id', 'product_id');
    }

    /**
     * Get the user that owns the checkout.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the registrations for the checkout
     *
     * @return HasMany<Registration, $this>
     */
    public function registrations(): HasMany
    {
        return $this->hasMany(Registration::class);
    }

    public function initialAmount(): int|float
    {
        return $this->products->sum('price');
    }

    public function grossAmountForInvoice(): float
    {
        $amount = abs((float) $this->amount);

        if ($this->amount > 0) {
            $amount += $this->deals->sum('amount');
        }

        return $amount;
    }

    public function regenerateId(): static
    {
        $checkout = $this->replicate();

        $checkout->push();

        foreach ($this->registrations()->get() as $registration) {
            $registration->update([
                'checkout_id' => $checkout->id,
            ]);
        }

        $this->invoice()->update([
            'checkout_id' => $checkout->id,
        ]);

        $this->apply('disable');
        $this->save();

        return $checkout;
    }

    public function gateway(): RedirectResponseInterface
    {
        $company = $this->campaign->partner;

        $gateway = Omnipay::create('Redsys_Redirect');

        $response = $gateway->purchase([
            'amount' => $this->amount,
            'currency' => 'EUR',
            'merchantId' => $company->merchant_code,
            'merchantName' => $company->name,
            'terminalId' => '1',
            'hmacKey' => $company->merchant_key,
            'transactionId' => sprintf('%012d', $this->id),
            'notifyUrl' => route('tpv.notify', ['checkout' => $this]),
            'returnUrl' => route('tpv.return', ['checkout' => $this, 't' => $this->token]),
            'consumerLanguage' => 'es',
            'description' => sprintf('Evento %s ', $company->name).now()->year,
            'testMode' => config('app.env') === 'local',
        ])->send();

        throw_unless($response instanceof RedirectResponseInterface, InvalidResponseException::class, 'Payment gateway did not return a redirect response.');

        return $response;
    }

    public function gatewayResponse(): ResponseInterface
    {
        $company = $this->campaign->partner;

        $gateway = Omnipay::create('Redsys_Redirect');

        $response = $gateway->completePurchase([
            'amount' => $this->amount,
            'currency' => 'EUR',
            'merchantId' => $company->merchant_code,
            'merchantName' => $company->name,
            'terminalId' => '1',
            'hmacKey' => $company->merchant_key,
            'transactionId' => sprintf('%012d', $this->id),
            'notifyUrl' => route('tpv.notify', ['checkout' => $this]),
            'returnUrl' => route('tpv.return', ['checkout' => $this, 't' => $this->token]),
            'consumerLanguage' => 'es',
            'description' => sprintf('Evento %s ', $company->name).now()->year,
            'testMode' => config('app.env') === 'local',
        ])->send();

        $data = array_change_key_case($response->getData(), CASE_LOWER);
        throw_if(($data['ds_order'] ?? null) !== sprintf('%012d', $this->id)
            || (string) ($data['ds_amount'] ?? '') !== (string) (int) round($this->amount * 100)
            || (string) ($data['ds_currency'] ?? '') !== '978'
            || (string) ($data['ds_merchantcode'] ?? '') !== (string) $company->merchant_code
            || (int) ($data['ds_terminal'] ?? 0) !== 1, InvalidResponseException::class, 'Payment response does not match the checkout.');

        return $response;
    }

    public function registrationsStatus(string $status): static
    {
        foreach ($this->registrations()->get() as $registration) {
            match ($status) {
                'accept' => $registration->accept(),
                'invite' => $registration->invite(),
                'cancel' => $registration->cancel(),
                'pay' => $registration->pay(),
                'hang' => $registration->hang(),
                'deny' => $registration->deny(),
                'verify' => $registration->verify(),
                default => throw new BadMethodCallException(sprintf('Unsupported registration transition [%s].', $status)),
            };
        }

        return $this;
    }

    public function applyAutomaticDiscount(): static
    {
        $discounts = $this->campaign->discounts()->where('automatic', true)->get();

        foreach ($this->products as $product) {
            $collection = $product->discounts()->where('automatic', true)->get();

            $discounts = $discounts->merge($collection);
        }

        // Sobre la colección, primero aplicar los cumulable TRUE, luego el de mayor amount calculado de los NO cumulables
        $cumulables = $discounts->where('cumulable', true);
        $noCumulables = $discounts->where('cumulable', false);

        foreach ($cumulables as $discount) {
            if ($discount->applicable($this)) {
                $discount->apply($this);
            }
        }

        $noCumulableDiscountToApply = null;
        foreach ($noCumulables as $discount) {
            if ($discount->applicable($this)) {
                if ($noCumulableDiscountToApply !== null) {
                    if ($discount->amount($this) > $noCumulableDiscountToApply->amount($this)) {
                        $noCumulableDiscountToApply = $discount;
                    }
                } else {
                    $noCumulableDiscountToApply = $discount;
                }
            }
        }

        if ($noCumulableDiscountToApply !== null) {
            $noCumulableDiscountToApply->apply($this);
        }

        return $this;
    }

    /**
     * @return mixed[]
     */
    public function mode(): array
    {
        $modes = $this->products->groupBy('mode');

        $count = [];
        foreach ($modes as $mode => $products) {
            $count[$mode] = $products->count();
        }

        return $count;
    }

    public function resendLastEmail(): static
    {
        $this->notifyUserByStatus();

        return $this;
    }

    private function notifyUserByStatus(): void
    {
        switch ($this->status) {
            case 'accepted':
                $notification = new CheckoutAcceptedNotification($this);
                break;
            case 'paid':
                $notification = new CheckoutPaidNotification($this);
                break;
            case 'pending':
            case 'processing':
                $notification = new CheckoutPendingNotification($this);
                break;
            case 'denied':
                $notification = new CheckoutDeniedNotification($this);
                break;
            case 'cancelled':
                $notification = new CheckoutCancelledNotification($this);
                break;
            default:
                $notification = new CheckoutCreatedNotification($this);
                break;
        }

        $this->user->notify($notification);
    }

    /** @return array{names: array<array-key, string>, counts: array<array-key, int>, prices: array<array-key, int>} */
    public function productsArray(): array
    {
        $names = [];
        $counts = [];
        $prices = [];

        foreach ($this->products->groupBy('id') as $key => $product) {
            $names[$key] = $product[0]->name;
            $counts[$key] = $product->count();
            $prices[$key] = intval($product[0]->price);
        }

        return [
            'names' => $names,
            'counts' => $counts,
            'prices' => $prices,
        ];
    }

    public function productQuantity(int|string $id): int
    {
        if ($id === self::PREMIOSMESA_ID) {
            return 1;
        }

        return $this->products->where('id', $id)->count();
    }

    public function guardAgainstAlreadyVerified(): void
    {
        throw_if($this->status === 'verified', Exception::class, 'Acceso realizado anteriormente');
    }

    /**
     * The attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'paid_at' => 'datetime:Y-m-d H:i:s',
        ];
    }
}
