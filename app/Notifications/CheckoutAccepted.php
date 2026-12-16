<?php

namespace App\Notifications;

use App\Mail\CheckoutAccepted as CheckoutAcceptedMailable;
use App\Models\Checkout;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\View;
use Spatie\Multitenancy\Jobs\TenantAware;

class CheckoutAccepted extends Notification implements ShouldQueue, TenantAware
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
        $folder = $this->checkout->campaign->folder;

        return $this->checkout->amount > 0
            && View::exists('emails.'.$folder.'.checkouts.accepted')
            && View::exists('emails.'.$folder.'.checkouts.accepted_plain');
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): CheckoutAcceptedMailable
    {
        return (new CheckoutAcceptedMailable($this->checkout))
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
