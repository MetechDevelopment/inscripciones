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

    /**
     * @var Registration
     */
    public $registration;

    /**
     * Create a new message instance.
     */
    public function __construct(Registration $registration)
    {
        $this->registration = $registration;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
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
            return $this->subject('Aforo completo')
                ->from($fromAddress, $fromName)
                ->view('emails.'.$folder.'.registrations.denied')
                ->text('emails.'.$folder.'.registrations.denied_plain');
        }
    }
}
