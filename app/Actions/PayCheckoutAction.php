<?php

namespace App\Actions;

use App\Models\Checkout;
use App\Notifications\CheckoutPaid as CheckoutPaidNotification;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Sebdesign\SM\Event\TransitionEvent;

class PayCheckoutAction
{
    public static function before(Checkout $checkout, TransitionEvent $event)
    {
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
