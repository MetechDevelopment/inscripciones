<?php

namespace App\Mail;

use App\Models\Checkout;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class CheckoutClaim extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    /**
     * @var Checkout
     */
    public $checkout;

    /**
     * Create a new message instance.
     */
    public function __construct(Checkout $checkout)
    {
        $this->checkout = $checkout;
    }

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        $partner = $this->checkout->campaign->partner;

        $protocol = config('app.env') === 'production' ? 'https' : 'http';
        $local = config('app.env') === 'production' ? '' : '.localhost';
        $rootUrl = sprintf('%s://%s%s', $protocol, $partner->url, $local);
        URL::useOrigin($rootUrl);
        config(['app.url' => $rootUrl.'/']);

        $folder = $this->checkout->campaign->folder;

        $fromAddress = $this->checkout->campaign->from_address;
        $fromName = $this->checkout->campaign->from_name;

        return $this->subject('Facturación incompleta')
            ->from($fromAddress, $fromName)
            ->view('emails.'.$folder.'.checkouts.claim')
            ->text('emails.'.$folder.'.checkouts.claim_plain');
    }
}
