<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Checkout;
use App\Notifications\CheckoutDenied as CheckoutDeniedNotification;
use Sebdesign\SM\Event\TransitionEvent;

class DenyCheckoutAction
{
    public static function before(Checkout $checkout, TransitionEvent $event): void
    {
        $checkout->registrationsStatus($event->getTransition());
    }

    public static function after(Checkout $checkout, TransitionEvent $event): void
    {
        $checkout->user->notify(new CheckoutDeniedNotification($checkout));
    }
}
