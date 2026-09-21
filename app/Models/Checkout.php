<?php

namespace App\Models;

use App\Notifications\CheckoutAccepted as CheckoutAcceptedNotification;
use App\Notifications\CheckoutCancelled as CheckoutCancelledNotification;
use App\Notifications\CheckoutCreated as CheckoutCreatedNotification;
use App\Notifications\CheckoutDenied as CheckoutDeniedNotification;
use App\Notifications\CheckoutPaid as CheckoutPaidNotification;
use App\Notifications\CheckoutPending as CheckoutPendingNotification;
use Exception;
use Iben\Statable\Statable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Omnipay\Omnipay;
use Spatie\Multitenancy\Models\Concerns\UsesTenantConnection;

class Checkout extends Model
{
    use HasFactory;
    use Statable;
    use UsesTenantConnection;

    public const PREMIOSMESA_ID = 16;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'product_id',
        'user_id',
        'amount',
        'paid_at',
        'token',
        'method',
        'status',
        'quantity',
        'tpv',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array
     */
    protected $casts = [
        'paid_at' => 'datetime:Y-m-d H:i:s',
    ];

    /**
     * Get the invoice associated with the checkout.
     */
    public function invoice()
    {
        return $this->hasOne(Invoice::class);
    }

    public function hasBillingData(): bool
    {
        return $this->invoice?->address !== null;
    }

    /**
     * Get the deal associated with the checkout.
     */
    public function deals()
    {
        return $this->hasMany(Deal::class);
    }

    protected function getGraph()
    {
        return 'checkout'; // the SM config to use
    }

    /**
     * Get the campaing tha owns the checkout.
     */
    public function getCampaignAttribute()
    {
        $product = $this->relationLoaded('products')
            ? $this->products->first()
            : $this->products()->first();

        if (! $product && $this->product_id) {
            $product = Product::find($this->product_id);
        }

        return $product ? Campaign::find($product->campaign_id) : null;
    }

    /**
     * Get the products associated to the checkout.
     */
    public function products()
    {
        return $this->hasManyThrough(Product::class, Registration::class, 'checkout_id', 'id', 'id', 'product_id');
    }

    /**
     * Get the user that owns the checkout.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the registrations for the checkout
     */
    public function registrations()
    {
        return $this->hasMany(Registration::class);
    }

    public function initialAmount()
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

    public function regenerateId()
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

    public function gateway()
    {
        $company = $this->campaign->partner;

        $gateway = Omnipay::create('Redsys_Redirect');

        return $gateway->purchase([
            'amount' => $this->amount,
            'currency' => 'EUR',
            'merchantId' => $company->merchant_code,
            'merchantName' => $company->name,
            'terminalId' => '1',
            'hmacKey' => $company->merchant_key,
            'transactionId' => sprintf('%012d', $this->id),
            'notifyUrl' => route('tpv.notify', ['checkout' => $this]),
            'returnUrl' => route('tpv.return', ['checkout' => $this]),
            'consumerLanguage' => 'es',
            'description' => "Evento {$company->name} ".now()->year,
            'testMode' => config('app.env') === 'local' ? true : false,
        ])->send();
    }

    public function gatewayResponse()
    {
        $company = $this->campaign->partner;

        $gateway = Omnipay::create('Redsys_Redirect');

        return $gateway->completePurchase([
            'amount' => $this->amount,
            'currency' => 'EUR',
            'merchantId' => $company->merchant_code,
            'merchantName' => $company->name,
            'terminalId' => '1',
            'hmacKey' => $company->merchant_key,
            'transactionId' => sprintf('%012d', $this->id),
            'notifyUrl' => route('tpv.notify', ['checkout' => $this]),
            'returnUrl' => route('tpv.return', ['checkout' => $this]),
            'consumerLanguage' => 'es',
            'description' => "Evento {$company->name} ".now()->year,
            'testMode' => config('app.env') === 'local' ? true : false,
        ])->send();
    }

    public function registrationsStatus(string $status)
    {
        foreach ($this->registrations()->get() as $registration) {
            $registration->$status();
        }

        return $this;
    }

    public function applyAutomaticDiscount()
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
                if ($noCumulableDiscountToApply) {
                    if ($discount->amount($this) > $noCumulableDiscountToApply->amount($this)) {
                        $noCumulableDiscountToApply = $discount;
                    }
                } else {
                    $noCumulableDiscountToApply = $discount;
                }
            }
        }

        if ($noCumulableDiscountToApply) {
            $noCumulableDiscountToApply->apply($this);
        }

        return $this;
    }

    public function mode()
    {
        $modes = $this->products->groupBy('mode');

        $count = [];
        foreach ($modes as $mode => $products) {
            $count[$mode] = $products->count();
        }

        return $count;
    }

    public function resendLastEmail()
    {
        $this->notifyUserByStatus();

        return $this;
    }

    private function notifyUserByStatus()
    {
        switch ($this->status) {
            case 'accepted':
                $notification = new CheckoutAcceptedNotification($this);
                break;
            case 'paid':
                $notification = new CheckoutPaidNotification($this);
                break;
            case 'pending':
                $notification = new CheckoutPendingNotification($this);
                break;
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

    public function productsArray()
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

    public function productQuantity($id)
    {
        if ($id === self::PREMIOSMESA_ID) {
            return 1;
        }

        return $this->products->where('id', $id)->count();
    }

    public function guardAgainstAlreadyVerified()
    {
        if ($this->status === 'verified') {
            throw new Exception('Acceso realizado anteriormente');
        }
    }
}
