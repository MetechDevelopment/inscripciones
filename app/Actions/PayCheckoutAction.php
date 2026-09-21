<?php

namespace App\Actions;

use App\Models\Checkout;
use App\Notifications\CheckoutPaid as CheckoutPaidNotification;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Sebdesign\SM\Event\TransitionEvent;

class PayCheckoutAction
{
    public static function before(Checkout $checkout, TransitionEvent $event)
    {
        if ($checkout->amount > 0 && ! $checkout->hasBillingData()) {
            throw ValidationException::withMessages([
                'billing' => 'Debes completar los datos de facturación antes de pagar.',
            ]);
        }

        $checkout->update(['paid_at' => Carbon::now()]);
        if ($checkout->amount > 0 && $checkout->invoice) {
            $checkout->invoice->update(['to_bill' => true]);
        }
        $checkout->registrationsStatus($event->getTransition());
    }

    public static function after(Checkout $checkout, TransitionEvent $event)
    {
        if (! Str::contains($checkout->user->email, '@ue.es')) {
            $checkout->user->notify(new CheckoutPaidNotification($checkout));
        }
    }
}
