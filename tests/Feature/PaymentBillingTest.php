<?php

namespace Tests\Feature;

use App\Actions\PayCheckoutAction;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\TpvController;
use App\Models\Address;
use App\Models\Checkout;
use App\Models\Invoice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Mockery;
use Mockery\MockInterface;
use Omnipay\Common\Message\ResponseInterface;
use Sebdesign\SM\Event\TransitionEvent;
use Tests\TestCase;

pest()->extend(TestCase::class);

test('positive checkout requires billing data', function (): void {
    $checkout = new Checkout(['amount' => 100]);
    $checkout->setRelation('invoice', null);

    expect($checkout->hasBillingData())->toBeFalse();

    $invoice = new Invoice;
    $invoice->setRelation('address', new Address);

    $checkout->setRelation('invoice', $invoice);

    expect($checkout->hasBillingData())->toBeTrue();
});

test('free checkout does not require billing data', function (): void {
    $checkout = new Checkout(['amount' => 0]);
    $checkout->setRelation('invoice', null);

    expect($checkout->hasBillingData())->toBeFalse();
});

test('purchase redirects to billing without billing data', function (): void {
    $checkout = new Checkout(['amount' => 100, 'status' => 'accepted']);
    $checkout->setAttribute('id', 123);
    $checkout->setAttribute('public_id', '01arz3ndektsv4rrffq69g5fav');
    $checkout->setAttribute('token', 'checkout-token');
    $checkout->setRelation('invoice', null);

    $response = (new CheckoutController)->purchase($checkout);

    expect($response)->toBeInstanceOf(RedirectResponse::class)
        ->and($response->getTargetUrl())->toBe(route('checkouts', ['checkout' => '01arz3ndektsv4rrffq69g5fav', 't' => 'checkout-token']));
});

test('tpv success does not mark positive checkout without billing data as paid', function (): void {
    $gatewayResponse = Mockery::mock(ResponseInterface::class);
    $gatewayResponse->shouldReceive('isSuccessful')->andReturn(true);
    $gatewayResponse->shouldReceive('getMessage')->andReturn('local fixture');

    /** @var Checkout&MockInterface $checkout */
    $checkout = Mockery::mock(Checkout::class)->makePartial();
    $checkout->setAttribute('amount', 100);
    $checkout->setRelation('invoice', null);
    $checkout->shouldReceive('gatewayResponse')->andReturn($gatewayResponse);
    $checkout->shouldNotReceive('apply');
    $checkout->shouldNotReceive('save');

    $request = Request::create('/tpv/notify', 'POST', [
        'Ds_MerchantParameters' => 'fixture',
        'Ds_Signature' => 'fixture',
        'Ds_SignatureVersion' => 'fixture',
    ]);

    $response = (new TpvController)->notify($request, $checkout);

    expect($response->getStatusCode())->toBe(204);
});

test('pay transition rejects positive checkout without billing data', function (): void {
    $checkout = new Checkout(['amount' => 100]);
    $checkout->setRelation('invoice', null);

    $this->expectException(ValidationException::class);

    /** @var TransitionEvent&MockInterface $event */
    $event = Mockery::mock(TransitionEvent::class);

    PayCheckoutAction::before($checkout, $event);
});
