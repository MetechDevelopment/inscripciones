<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Checkout;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;

class CheckoutTest extends TestCase
{
    public function test_invoice_gross_amount_uses_the_persisted_checkout_amount(): void
    {
        $checkout = new Checkout(['amount' => 500]);
        $checkout->setRelation('deals', new Collection);

        $this->assertSame(500.0, $checkout->grossAmountForInvoice());
    }

    public function test_invoice_gross_amount_restores_the_amount_before_discounts(): void
    {
        $checkout = new Checkout(['amount' => 450]);
        $checkout->setRelation('deals', new Collection([
            ['amount' => 50],
        ]));

        $this->assertSame(500.0, $checkout->grossAmountForInvoice());
    }
}
