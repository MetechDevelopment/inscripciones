<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Checkout;
use Illuminate\Support\Collection;

test('invoice gross amount uses the persisted checkout amount', function (): void {
    $checkout = new Checkout(['amount' => 500]);
    $checkout->setRelation('deals', new Collection);

    expect($checkout->grossAmountForInvoice())->toBe(500.0);
});

test('invoice gross amount restores the amount before discounts', function (): void {
    $checkout = new Checkout(['amount' => 450]);
    $checkout->setRelation('deals', new Collection([
        ['amount' => 50],
    ]));

    expect($checkout->grossAmountForInvoice())->toBe(500.0);
});
