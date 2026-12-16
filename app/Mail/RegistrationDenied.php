<?php

namespace App\Mail;

use App\Models\Registration;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class RegistrationDenied extends Mailable
{
    use Queueable;
    use SerializesModels;

    public Registration $registration;

    /**
     * Create a new message instance.
     */
    public function __construct(Registration $registration)
    {
        $this->registration = $registration;
    }

    /**
     * Build the message.
     */
    public function build(): ?self
    {
        $protocol = config('app.env') === 'production' ? 'https' : 'http';
        $local = config('app.env') === 'production' ? '' : '.localhost';
        $rootUrl = sprintf('%s://%s%s', $protocol, $this->registration->campaign->partner->url, $local);
        URL::useOrigin($rootUrl);
        config(['app.url' => $rootUrl.'/']);

        $folder = $this->registration->campaign->folder;
        $fromAddress = $this->registration->campaign->from_address;
        $fromName = $this->registration->campaign->from_name;

        if (view()->exists('emails.'.$folder.'.registrations.denied')) {
            $this->subject('Aforo completo')
                ->from($fromAddress, $fromName);

            $this->view = 'emails.'.$folder.'.registrations.denied';
            $this->textView = 'emails.'.$folder.'.registrations.denied_plain';

            return $this;
        }

        return null;
    }
}
