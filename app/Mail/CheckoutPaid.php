<?php

namespace App\Mail;

use App\Models\Campaign;
use App\Models\Checkout;
use App\Models\Registration;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

class CheckoutPaid extends Mailable
{
    use Queueable;
    use SerializesModels;

    public Checkout $checkout;

    public ?Registration $registration = null;

    /** @var Collection<int, Registration>|null */
    public ?Collection $registrations = null;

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
        $this->allocatePaidCodes();

        $protocol = config('app.env') === 'production' ? 'https' : 'http';
        $local = config('app.env') === 'production' ? '' : '.localhost';
        $rootUrl = sprintf('%s://%s%s', $protocol, $this->checkout->campaign->partner->url, $local);
        URL::useOrigin($rootUrl);
        config(['app.url' => $rootUrl.'/']);

        $folder = $this->checkout->campaign->folder;
        $fromAddress = $this->checkout->campaign->from_address;
        $fromName = $this->checkout->campaign->from_name;

        $this->subject('Bienvenido al encuentro')
            ->from($fromAddress, $fromName);

        $this->view = 'emails.'.$folder.'.checkouts.paid';
        $this->textView = 'emails.'.$folder.'.checkouts.paid_plain';

        return $this;
    }

    private function allocatePaidCodes(): void
    {
        $this->registrations = collect();

        if ($this->checkout->status !== 'paid' || $this->checkout->amount <= 0) {
            return;
        }

        $campaign = $this->checkout->campaign;

        if ($campaign === null || $campaign->paid_code_counter === null) {
            return;
        }

        $this->registrations = DB::connection('tenant')->transaction(function () use ($campaign) {
            $lockedCampaign = Campaign::query()
                ->whereKey($campaign->id)
                ->lockForUpdate()
                ->first();

            if ($lockedCampaign === null || $lockedCampaign->paid_code_counter === null) {
                return collect();
            }

            $registrations = $this->checkout->registrations()
                ->whereHas('product', function (Builder $query) use ($lockedCampaign): void {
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
                ->whereHas('product', function (Builder $query) use ($lockedCampaign): void {
                    $query->where('campaign_id', $lockedCampaign->id);
                })
                ->orderBy('id')
                ->get();
        });
    }
}
