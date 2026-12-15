<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Checkout;
use Sebdesign\SM\Event\TransitionEvent;

class VerifyCheckoutAction
{
    public static function before(Checkout $checkout, TransitionEvent $event): void
    {
        $checkout->registrationsStatus($event->getTransition());
    }

    public static function after(Checkout $checkout, TransitionEvent $event): void
    {
        // Verification sends no notification; it is status-only
    }
}
