<?php

namespace App\Notifications;

use App\Mail\InvoiceCreated as InvoiceCreatedMailable;
use App\Models\Invoice;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Spatie\Multitenancy\Jobs\TenantAware;

class InvoiceCreated extends Notification implements ShouldQueue, TenantAware
{
    use Queueable;

    public int $tries = 1;

    public Invoice $invoice;

    /**
     * Create a new notification instance.
     */
    public function __construct(Invoice $invoice)
    {
        $this->invoice = $invoice;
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
    public function toMail(object $notifiable): InvoiceCreatedMailable
    {
        return (new InvoiceCreatedMailable($this->invoice))
            ->mailer($this->invoice->checkout->campaign->mailer)
            ->to($this->invoice->checkout->user);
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
