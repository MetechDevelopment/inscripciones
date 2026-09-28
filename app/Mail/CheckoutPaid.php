<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use App\Models\Checkout;
use App\Models\Campaign;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

class CheckoutPaid extends Mailable
{
    use Queueable;
    use SerializesModels;

    public $checkout;
    public $registration;
    public $registrations;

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
        $this->allocatePaidCodes();

        $protocol = config('app.env') === 'production' ? 'https' : 'http';
        $local = config('app.env') === 'production' ? '' : '.localhost';
        $rootUrl = "$protocol://{$this->checkout->campaign->partner->url}$local";
        URL::forceRootUrl($rootUrl);
        config(['app.url' => $rootUrl . '/']);

        $folder = $this->checkout->campaign->folder;
        $name = $this->checkout->campaign->partner->name;
        $fromAddress = $this->checkout->campaign->from_address;
        $fromName = $this->checkout->campaign->from_name;

        // return $this->subject($name . ' ' . ($name === 'Expansión' ? 'le' : 'te') . ' da la Bienvenida')
        return $this->subject('Bienvenido al encuentro')
            ->from($fromAddress, $fromName)
            ->view('emails.' . $folder . '.checkouts.paid')
            ->text('emails.' . $folder . '.checkouts.paid_plain');
    }

    private function allocatePaidCodes(): void
    {
        $this->registrations = collect();

        if ($this->checkout->status !== 'paid' || $this->checkout->amount <= 0) {
            return;
        }

        $campaign = $this->checkout->campaign;

        if (! $campaign || $campaign->paid_code_counter === null) {
            return;
        }

        $this->registrations = DB::connection('tenant')->transaction(function () use ($campaign) {
            $lockedCampaign = Campaign::query()
                ->whereKey($campaign->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedCampaign || $lockedCampaign->paid_code_counter === null) {
                return collect();
            }

            $registrations = $this->checkout->registrations()
                ->whereHas('product', function ($query) use ($lockedCampaign) {
                    $query->where('campaign_id', $lockedCampaign->id);
                })
                ->orderBy('id')
                ->get();

            $counter = (int) $lockedCampaign->paid_code_counter;
            $codesAdded = false;

            foreach ($registrations as $registration) {
                if ($registration->paid_code !== null) {
                    continue;
                }

                $registration->paid_code = sprintf('LUX_%02d', ++$counter);
                $registration->save();
                $codesAdded = true;
            }

            if ($codesAdded) {
                $lockedCampaign->paid_code_counter = $counter;
                $lockedCampaign->save();
            }

            return $this->checkout->registrations()
                ->whereHas('product', function ($query) use ($lockedCampaign) {
                    $query->where('campaign_id', $lockedCampaign->id);
                })
                ->orderBy('id')
                ->get();
        });
    }
}
