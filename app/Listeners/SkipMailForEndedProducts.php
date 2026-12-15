<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Models\Checkout;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Registration;
use App\Services\MailSafetyLimits;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;

class SkipMailForEndedProducts
{
    public function handle(MessageSending $event): ?bool
    {
        if ($this->skipEndedProducts($event) === false) {
            Log::notice('Mail blocked.', ['reason' => 'event_ended']);

            return false;
        }

        if (Context::getHidden('api_mail') !== true || resolve(MailSafetyLimits::class)->reserveMail()) {
            return null;
        }

        return false;
    }

    private function skipEndedProducts(MessageSending $event): ?bool
    {
        $invoice = $event->data['invoice'] ?? null;
        $checkout = $invoice instanceof Invoice ? $invoice->checkout : ($event->data['checkout'] ?? null);
        $registration = $event->data['registration'] ?? null;

        $product = $event->data['product'] ?? null;

        if ($checkout instanceof Checkout) {
            $products = Product::query()->where(function (Builder $query) use ($checkout): void {
                $query->whereKey($checkout->product_id)
                    ->orWhereIn('id', $checkout->registrations()->select('product_id'));
            });
        } elseif ($registration instanceof Registration) {
            $products = $registration->product();
        } elseif ($product instanceof Product) {
            $products = Product::query()->whereKey($product->getKey());
        } else {
            return null;
        }

        return $products->where('end_date', '<', now())->exists() ? false : null;
    }
}
