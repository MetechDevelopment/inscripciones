<?php

namespace App\Mail;

use App\Models\Checkout;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class CheckoutCancelled extends Mailable
{
    use Queueable;
    use SerializesModels;

    public Checkout $checkout;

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

        if ($this->checkout->status === 'paid') {
            $this->subject('Cancelación de asistencia')
                ->from($fromAddress, $fromName);

            $this->view = 'emails.'.$folder.'.checkouts.cancelled_paid';
            $this->textView = 'emails.'.$folder.'.checkouts.cancelled_paid_plain';

            return $this;
        }

        $this->subject('Cancelación de asistencia')
            ->from($fromAddress, $fromName);

        $this->view = 'emails.'.$folder.'.checkouts.cancelled';
        $this->textView = 'emails.'.$folder.'.checkouts.cancelled_plain';

        return $this;
    }
}
