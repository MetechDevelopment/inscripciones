<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\CreatesPublicCheckout;
use Tests\TestCase;

abstract class TicketQrCodeTest extends TestCase
{
    use CreatesPublicCheckout;
    use RefreshDatabase;
}

pest()->extend(TicketQrCodeTest::class);

test('checkout ticket renders an unescaped svg with its original size and background', function (): void {
    $checkout = $this->publicCheckout();

    $this->get(route('tickets.show.checkout', [$checkout, $checkout->token]))->assertOk()->assertSeeHtml('<svg xmlns="http://www.w3.org/2000/svg" width="200" height="200"')->assertSeeHtml('fill="#f3f4f6"')
        ->assertSee($checkout->token);
});

dataset('registrationTicketRoutes', function (): array {
    return [
        'individual ticket' => ['tickets.show'],
        'checkout registrations' => ['tickets.show.registrations'],
    ];
});

test('registration ticket renders an unescaped svg with its original size and brand colour', function (string $route): void {
    $checkout = $this->publicCheckout();
    $registration = $checkout->registrations()->sole();
    $registration->update(['asigned' => true]);

    $parameters = $route === 'tickets.show'
        ? [$registration, $registration->unique_id]
        : [$checkout, $checkout->token];

    $this->get(route($route, $parameters))->assertOk()->assertSeeHtml('<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100"')->assertSeeHtml('fill="#1c776b"')
        ->assertSee($registration->unique_id);
})->with('registrationTicketRoutes');
