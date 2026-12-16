<?php

namespace App\Mail;

use App\Models\Registration;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class RegistrationPaid extends Mailable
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
    public function build(): self
    {
        $protocol = config('app.env') === 'production' ? 'https' : 'http';
        $local = config('app.env') === 'production' ? '' : '.localhost';
        $rootUrl = sprintf('%s://%s%s', $protocol, $this->registration->campaign->partner->url, $local);
        URL::useOrigin($rootUrl);
        config(['app.url' => $rootUrl.'/']);

        $folder = $this->registration->campaign->folder;
        $fromAddress = $this->registration->campaign->from_address;
        $fromName = $this->registration->campaign->from_name;

        $this->subject('Bienvenido al '.$this->registration->product->name)
            ->from($fromAddress, $fromName);

        $this->view = 'emails.'.$folder.'.registrations.paid';
        $this->textView = 'emails.'.$folder.'.registrations.paid_plain';

        return $this;
    }
}
