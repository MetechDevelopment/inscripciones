<?php

namespace App\Listeners;

use App\Events\CheckoutCancelled;
use Illuminate\Contracts\Queue\ShouldQueue;
use Spatie\Multitenancy\Jobs\TenantAware;

class CancelInvoice implements ShouldQueue, TenantAware
{
    /**
     * Create the event listener.s
     */
    public function __construct()
    {
        //
    }

    /**
     * Handle the event.
     */
    public function handle(CheckoutCancelled $event): void
    {
        $checkout = $event->checkout;
        $invoice = $checkout->invoice;

        if ($invoice !== null && $checkout->status === 'cancelled') {
            if (! in_array($invoice->billed_at, [null, '', '0'], true)) {
                $negativeCheckout = $checkout->replicate();
                $negativeCheckout->amount = $checkout->amount * -1;
                $negativeCheckout->status = 'paid';

                $negativeCheckout->push();

                foreach ($checkout->registrations()->get() as $registration) {
                    $negativeCheckout->registrations()->create($registration->toArray());
                }

                $negativeCheckout->invoice()->create([
                    'address_id' => $invoice->address_id,
                ]);
            } else {
                $invoice->delete();
            }
        }
    }
}
