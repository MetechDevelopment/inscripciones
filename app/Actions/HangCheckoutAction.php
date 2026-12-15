<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Checkout;
use App\Notifications\CheckoutPending as CheckoutPendingNotification;
use Sebdesign\SM\Event\TransitionEvent;

class HangCheckoutAction
{
    public static function before(Checkout $checkout, TransitionEvent $event): void
    {
        $checkout->registrationsStatus($event->getTransition());

        $checkout->update(['method' => 'transfer']);
    }

    public static function after(Checkout $checkout, TransitionEvent $event): void
    {
        $checkout->user->notify(new CheckoutPendingNotification($checkout));
    }
}
