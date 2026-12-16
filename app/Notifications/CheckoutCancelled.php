<?php

namespace App\Notifications;

use App\Mail\CheckoutCancelled as CheckoutCancelledMailable;
use App\Models\Checkout;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Spatie\Multitenancy\Jobs\TenantAware;

class CheckoutCancelled extends Notification implements ShouldQueue, TenantAware
{
    use Queueable;

    public int $tries = 1;

    public Checkout $checkout;

    /**
     * Create a new notification instance.
     */
    public function __construct(Checkout $checkout)
    {
        $this->checkout = $checkout;
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return list<'mail'>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): CheckoutCancelledMailable
    {
        return (new CheckoutCancelledMailable($this->checkout))
            ->mailer($this->checkout->campaign->mailer)
            ->to($this->checkout->user);
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array{}
     */
    public function toArray(object $notifiable): array
    {
        return [
            //
        ];
    }
}
