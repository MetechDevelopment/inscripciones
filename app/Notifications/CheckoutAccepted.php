<?php

namespace App\Notifications;

use App\Mail\CheckoutAccepted as CheckoutAcceptedMailable;
use App\Models\Checkout;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\View;
use Spatie\Multitenancy\Jobs\TenantAware;

class CheckoutAccepted extends Notification implements ShouldQueue, TenantAware
{
    use Queueable;

    public int $tries = 1;

    /**
     * @var Checkout
     */
    public $checkout;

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
     * @param  mixed  $notifiable
     */
    public function via($notifiable): array
    {
        return ['mail'];
    }

    /**
     * Determine if the notification should be sent.
     *
     * @param  mixed  $notifiable
     * @param  string  $channel
     */
    public function shouldSend($notifiable, $channel): bool
    {
        $folder = $this->checkout->campaign->folder;

        return $this->checkout->amount > 0
            && View::exists('emails.'.$folder.'.checkouts.accepted')
            && View::exists('emails.'.$folder.'.checkouts.accepted_plain');
    }

    /**
     * Get the mail representation of the notification.
     *
     * @param  mixed  $notifiable
     * @return MailMessage
     */
    public function toMail($notifiable)
    {
        return (new CheckoutAcceptedMailable($this->checkout))
            ->mailer($this->checkout->campaign->mailer)
            ->to($this->checkout->user);
    }

    /**
     * Get the array representation of the notification.
     *
     * @param  mixed  $notifiable
     */
    public function toArray($notifiable): array
    {
        return [
            //
        ];
    }
}
