<?php

namespace App\Mail;

use App\Models\Invoice;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

class InvoiceCreated extends Mailable
{
    use Queueable;
    use SerializesModels;

    public Invoice $invoice;

    /**
     * Create a new message instance.
     */
    public function __construct(Invoice $invoice)
    {
        $this->invoice = $invoice;
    }

    /**
     * Build the message.
     */
    public function build(): self
    {
        $protocol = config('app.env') === 'production' ? 'https' : 'http';
        $local = config('app.env') === 'production' ? '' : '.localhost';
        $rootUrl = sprintf('%s://%s%s', $protocol, $this->invoice->checkout->campaign->partner->url, $local);
        URL::useOrigin($rootUrl);
        config(['app.url' => $rootUrl.'/']);

        $folder = $this->invoice->checkout->campaign->folder;
        $fromAddress = $this->invoice->checkout->campaign->from_address;
        $fromName = $this->invoice->checkout->campaign->from_name;

        $this->subject('Aquí tiene su factura')
            ->from($fromAddress, $fromName);

        $this->view = 'emails.'.$folder.'.invoices.created';
        $this->textView = 'emails.'.$folder.'.invoices.created_plain';

        return $this;
    }
}
