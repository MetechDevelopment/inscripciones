<?php

namespace App\Notifications;

use App\Mail\CheckoutClaim as CheckoutClaimMailable;
use App\Models\Checkout;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Spatie\Multitenancy\Jobs\TenantAware;

class CheckoutClaim extends Notification implements ShouldQueue, TenantAware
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
     * Determine if the notification should be sent.
     */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $this->checkout->amount > 0;
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): CheckoutClaimMailable
    {
        return (new CheckoutClaimMailable($this->checkout))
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
