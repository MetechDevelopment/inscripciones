<?php

namespace App\Actions;

use App\Models\Checkout;
use Sebdesign\SM\Event\TransitionEvent;

class VerifyCheckoutAction
{
    public static function before(Checkout $checkout, TransitionEvent $event)
    {
        $checkout->registrationsStatus($event->getTransition());
    }

    public static function after(Checkout $checkout, TransitionEvent $event)
    {
        // Verification sends no notification; it is status-only
    }
}
