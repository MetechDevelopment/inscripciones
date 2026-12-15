<?php

namespace App\Listeners;

use App\Events\CheckoutCreated as CheckoutCreatedEvent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Spatie\Multitenancy\Jobs\TenantAware;

class CheckoutCreated implements ShouldQueue, TenantAware
{
    const PREMIOSMESA_ID = 16;

    /**
     * Create the event listener.
     */
    public function __construct()
    {
        //
    }

    /**
     * Handle the event.
     */
    public function handle(CheckoutCreatedEvent $event): void
    {
        if ($event->checkout->products()->where('products.id', self::PREMIOSMESA_ID)->count()) {
            $this->mesaJuridicoTenInscriptions($event->checkout);
        }
    }

    private function mesaJuridicoTenInscriptions($checkout): void
    {
        $registrations = $checkout->registrations;
        $registration = $checkout->registrations[0];
        $count = 10 - $registrations->count();

        for ($i = 1; $i <= $count; $i++) {
            $newRegistration = $registration->replicate();
            $newRegistration->save();
        }
    }
}
