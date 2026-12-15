<?php

declare(strict_types=1);

namespace App\Actions;

use App\Events\CheckoutCancelled;
use App\Models\Checkout;
use App\Notifications\CheckoutCancelled as CheckoutCancelledNotification;
use Sebdesign\SM\Event\TransitionEvent;

class CancelCheckoutAction
{
    public static function before(Checkout $checkout, TransitionEvent $event): void
    {
        $checkout->registrationsStatus($event->getTransition());
    }

    public static function after(Checkout $checkout, TransitionEvent $event): void
    {
        event(new CheckoutCancelled($checkout));

        $checkout->user->notify(new CheckoutCancelledNotification($checkout));
    }
}
