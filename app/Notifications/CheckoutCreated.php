<?php

namespace App\Notifications;

use App\Mail\CheckoutCreated as CheckoutCreatedMailable;
use App\Models\Checkout;
use App\Services\ClaimRegistrationAcknowledgement;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Spatie\Multitenancy\Jobs\TenantAware;
use Throwable;

class CheckoutCreated extends Notification implements ShouldQueue, TenantAware
{
    use Queueable;

    public int $tries = 1;

    /** @var list<int> */
    public array $acknowledgementProductIds = [];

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

    public function shouldSend(object $notifiable, string $channel): bool
    {
        try {
            $this->acknowledgementProductIds = resolve(ClaimRegistrationAcknowledgement::class)->claim($this->checkout);
        } catch (Throwable $throwable) {
            Log::error('Registration acknowledgement blocked.', ['reason' => 'storage_unavailable', 'exception' => $throwable::class]);

            return false;
        }

        if ($this->acknowledgementProductIds === []) {
            Log::notice('Registration acknowledgement blocked.', ['reason' => 'duplicate', 'checkout_id' => $this->checkout->id]);

            return false;
        }

        return true;
    }

    public function toMail(object $notifiable): CheckoutCreatedMailable
    {
        return (new CheckoutCreatedMailable($this->checkout, $this->acknowledgementProductIds))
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
