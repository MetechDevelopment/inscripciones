<?php

namespace App\Notifications;

use App\Mail\RegistrationDenied as RegistrationMailable;
use App\Models\Registration;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\View;
use Spatie\Multitenancy\Jobs\TenantAware;

class RegistrationDenied extends Notification implements ShouldQueue, TenantAware
{
    use Queueable;

    public int $tries = 1;

    /**
     * @var Registration
     */
    public $registration;

    /**
     * Create a new notification instance.
     */
    public function __construct(Registration $registration)
    {
        $this->registration = $registration;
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
        $folder = $this->registration->campaign->folder;

        return View::exists('emails.'.$folder.'.registrations.denied')
            && View::exists('emails.'.$folder.'.registrations.denied_plain');
    }

    /**
     * Get the mail representation of the notification.
     *
     * @param  mixed  $notifiable
     * @return MailMessage
     */
    public function toMail($notifiable)
    {
        return (new RegistrationMailable($this->registration))
            ->mailer($this->registration->campaign->mailer)
            ->to($this->registration->user);
    }
}
