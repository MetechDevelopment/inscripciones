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

    public $registration;

    /**
     * Create a new notification instance.
     *
     * @return void
     */
    public function __construct(Registration $registration)
    {
        $this->registration = $registration;
    }

    /**
     * Get the notification's delivery channels.
     *
     * @param  mixed  $notifiable
     * @return array
     */
    public function via($notifiable)
    {
        return ['mail'];
    }

    /**
     * Determine if the notification should be sent.
     *
     * @param  mixed  $notifiable
     * @param  string  $channel
     * @return bool
     */
    public function shouldSend($notifiable, $channel)
    {
        $folder = $this->registration->campaign->folder;

        return View::exists('emails.' . $folder . '.registrations.denied')
            && View::exists('emails.' . $folder . '.registrations.denied_plain');
    }

    /**
     * Get the mail representation of the notification.
     *
     * @param  mixed  $notifiable
     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail($notifiable)
    {
        return (new RegistrationMailable($this->registration))
            ->mailer($this->registration->campaign->mailer)
            ->to($this->registration->user);
    }
}
