<?php

namespace App\Mail;

use App\Models\Checkout;
use App\Models\Registration;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class CheckoutPending extends Mailable
{
    use Queueable;
    use SerializesModels;

    public Checkout $checkout;

    public ?Registration $registration = null;

    /**
     * Create a new message instance.
     */
    public function __construct(Checkout $checkout)
    {
        $this->checkout = $checkout;
    }

    /**
     * Build the message.
     */
    public function build(): self
    {
        $protocol = config('app.env') === 'production' ? 'https' : 'http';
        $local = config('app.env') === 'production' ? '' : '.localhost';
        $rootUrl = sprintf('%s://%s%s', $protocol, $this->checkout->campaign->partner->url, $local);
        URL::useOrigin($rootUrl);
        config(['app.url' => $rootUrl.'/']);

        $folder = $this->checkout->campaign->folder;
        $fromAddress = $this->checkout->campaign->from_address;
        $fromName = $this->checkout->campaign->from_name;

        $this->subject('Pago por transferencia')
            ->from($fromAddress, $fromName);

        $this->view = 'emails.'.$folder.'.checkouts.notpaid';
        $this->textView = 'emails.'.$folder.'.checkouts.notpaid_plain';

        return $this;
    }
}
