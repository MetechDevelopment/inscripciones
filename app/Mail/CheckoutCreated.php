<?php

namespace App\Mail;

use App\Models\Checkout;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class CheckoutCreated extends Mailable
{
    use Queueable;
    use SerializesModels;

    /**
     * @var Checkout
     */
    public $checkout;

    /** @param list<int> $acknowledgementProductIds */
    public function __construct(Checkout $checkout, public array $acknowledgementProductIds = [])
    {
        $this->checkout = clone $checkout;

        if ($acknowledgementProductIds !== []) {
            $this->checkout->setRelation('products', $checkout->products()->whereIn('products.id', $acknowledgementProductIds)->get());
            $this->checkout->setRelation('registrations', $checkout->registrations()->whereIn('product_id', $acknowledgementProductIds)->get());
        }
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

        return $this->subject('Solicitud registrada')
            ->from($fromAddress, $fromName)
            ->with([
                'partner' => $partner,
                'acknowledgementEventNames' => $this->checkout->products->unique('id')->pluck('name')->implode(', '),
            ])
            ->view('emails.'.$folder.'.checkouts.created')
            ->text('emails.'.$folder.'.checkouts.created_plain');
    }
}
