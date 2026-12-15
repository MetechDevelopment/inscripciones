<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Checkout;
use App\Notifications\CheckoutAccepted as CheckoutAcceptedNotification;
use Sebdesign\SM\Event\TransitionEvent;

class AcceptCheckoutAction
{
    public static function before(Checkout $checkout, TransitionEvent $event): void
    {
        $checkout->registrationsStatus($event->getTransition());
    }

    public static function after(Checkout $checkout, TransitionEvent $event): void
    {
        $checkout->user->notify(new CheckoutAcceptedNotification($checkout));
    }
}
