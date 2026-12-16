<?php

namespace App\Notifications;

use App\Mail\RegistrationDenied as RegistrationMailable;
use App\Models\Registration;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\View;
use Spatie\Multitenancy\Jobs\TenantAware;

class RegistrationDenied extends Notification implements ShouldQueue, TenantAware
{
    use Queueable;

    public int $tries = 1;

    public Registration $registration;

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
        $folder = $this->registration->campaign->folder;

        return View::exists('emails.'.$folder.'.registrations.denied')
            && View::exists('emails.'.$folder.'.registrations.denied_plain');
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): RegistrationMailable
    {
        return (new RegistrationMailable($this->registration))
            ->mailer($this->registration->campaign->mailer)
            ->to($this->registration->user);
    }
}
