<?php

namespace App\Mail;

use App\Models\Checkout;
use App\Models\Discount;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;
use Spatie\Multitenancy\Jobs\TenantAware;

class CheckoutAccepted extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public $checkout;

    /**
     * Create a new message instance.
     *
     * @return void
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
        $rootUrl = "$protocol://{$partner->url}$local";
        URL::forceRootUrl($rootUrl);
        config(['app.url' => $rootUrl . '/']);

        $promo = $this->checkout->registrations()->where('status', 'accepted')->first()->promo;
        $discount = Discount::where('code', $promo)->first();

        $folder = $this->checkout->campaign->folder;

        $fromAddress = $this->checkout->campaign->from_address;
        $fromName = $this->checkout->campaign->from_name;

        return $this->subject('Pago ' . $this->checkout->campaign->name)
            ->from($fromAddress, $fromName)
            ->with([
                'promo' => $promo,
                'discount' => $discount,
                'partner' => $partner,
            ])
            ->view('emails.' . $folder . '.checkouts.accepted')
            ->text('emails.' . $folder . '.checkouts.accepted_plain');
    }
}
