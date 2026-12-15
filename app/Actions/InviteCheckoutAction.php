<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Checkout;
use App\Notifications\CheckoutPaid as CheckoutPaidNotification;
use Illuminate\Support\Facades\Date;
use Sebdesign\SM\Event\TransitionEvent;

class InviteCheckoutAction
{
    public static function before(Checkout $checkout, TransitionEvent $event): void
    {
        $checkout->update(['paid_at' => Date::now(), 'amount' => 0]);
        $checkout->registrationsStatus($event->getTransition());
    }

    public static function after(Checkout $checkout, TransitionEvent $event): void
    {
        $checkout->user->notify(new CheckoutPaidNotification($checkout));
    }
}
