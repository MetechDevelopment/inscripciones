<?php

namespace Tests\Feature;

use App\Actions\PayCheckoutAction;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\TpvController;
use App\Models\Address;
use App\Models\Checkout;
use App\Models\Invoice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Mockery;
use Sebdesign\SM\Event\TransitionEvent;
use Tests\TestCase;

class PaymentBillingTest extends TestCase
{
    public function test_positive_checkout_requires_billing_data(): void
    {
        $checkout = new Checkout(['amount' => 100]);
        $checkout->setRelation('invoice', null);

        $this->assertFalse($checkout->hasBillingData());

        $invoice = new Invoice;
        $invoice->setRelation('address', new Address);
        $checkout->setRelation('invoice', $invoice);

        $this->assertTrue($checkout->hasBillingData());
    }

    public function test_free_checkout_does_not_require_billing_data(): void
    {
        $checkout = new Checkout(['amount' => 0]);
        $checkout->setRelation('invoice', null);

        $this->assertFalse($checkout->hasBillingData());
    }

    public function test_payment_screen_redirects_to_billing_without_billing_data(): void
    {
        $checkout = new Checkout(['amount' => 100]);
        $checkout->setAttribute('id', 123);
        $checkout->setAttribute('token', 'checkout-token');
        $checkout->setRelation('invoice', null);

        $response = (new CheckoutController)->payment($checkout);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(
            route('checkouts', ['checkout' => 123, 't' => 'checkout-token']),
            $response->getTargetUrl()
        );
    }

    public function test_purchase_redirects_to_billing_without_billing_data(): void
    {
        $checkout = Mockery::mock(Checkout::class)->makePartial();
        $checkout->setAttribute('amount', 100);
        $checkout->setAttribute('id', 123);
        $checkout->setAttribute('token', 'checkout-token');
        $checkout->setRelation('invoice', null);
        $checkout->shouldNotReceive('gateway');

        $response = (new CheckoutController)->purchase($checkout);

        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertSame(
            route('checkouts', ['checkout' => 123, 't' => 'checkout-token']),
            $response->getTargetUrl()
        );
    }

    public function test_tpv_success_does_not_mark_positive_checkout_without_billing_data_as_paid(): void
    {
        $gatewayResponse = Mockery::mock();
        $gatewayResponse->shouldReceive('isSuccessful')->twice()->andReturnTrue();
        $gatewayResponse->shouldReceive('getMessage')->once()->andReturn('local fixture');

        $checkout = Mockery::mock(Checkout::class)->makePartial();
        $checkout->setAttribute('amount', 100);
        $checkout->setRelation('invoice', null);
        $checkout->shouldReceive('gatewayResponse')->once()->andReturn($gatewayResponse);
        $checkout->shouldNotReceive('apply');
        $checkout->shouldNotReceive('save');

        $response = (new TpvController)->notify($checkout);

        $this->assertSame(204, $response->getStatusCode());
    }

    public function test_pay_transition_rejects_positive_checkout_without_billing_data(): void
    {
        $checkout = new Checkout(['amount' => 100]);
        $checkout->setRelation('invoice', null);

        $this->expectException(ValidationException::class);

        PayCheckoutAction::before($checkout, Mockery::mock(TransitionEvent::class));
    }
}
