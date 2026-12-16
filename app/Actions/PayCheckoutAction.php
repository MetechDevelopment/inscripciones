<?php

namespace App\Actions;

use App\Models\Checkout;
use App\Notifications\CheckoutPaid as CheckoutPaidNotification;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Sebdesign\SM\Event\TransitionEvent;

class PayCheckoutAction
{
    public static function before(Checkout $checkout, TransitionEvent $event): void
    {
        if ($checkout->amount > 0 && ! $checkout->hasBillingData()) {
            throw ValidationException::withMessages([
                'billing' => 'Debes completar los datos de facturación antes de pagar.',
            ]);
        }

        $checkout->update(['paid_at' => Date::now()]);
        if ($checkout->amount > 0 && $checkout->invoice !== null) {
            $checkout->invoice->update(['to_bill' => true]);
        }

        $checkout->registrationsStatus($event->getTransition());
    }

    public static function after(Checkout $checkout, TransitionEvent $event): void
    {
        if (! Str::contains($checkout->user->email, '@ue.es')) {
            $checkout->user->notify(new CheckoutPaidNotification($checkout));
        }
    }
}
