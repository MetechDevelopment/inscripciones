<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\CreatesPublicCheckout;
use Tests\TestCase;

class TicketQrCodeTest extends TestCase
{
    use CreatesPublicCheckout;
    use RefreshDatabase;

    public function test_checkout_ticket_renders_an_unescaped_svg_with_its_original_size_and_background(): void
    {
        $checkout = $this->publicCheckout();

        $this->get(route('tickets.show.checkout', [$checkout, $checkout->token]))->assertOk()->assertSeeHtml('<svg xmlns="http://www.w3.org/2000/svg" width="200" height="200"')->assertSeeHtml('fill="#f3f4f6"')
            ->assertSee($checkout->token);
    }

    /** @return array<string, array{string}> */
    public static function registrationTicketRoutes(): array
    {
        return [
            'individual ticket' => ['tickets.show'],
            'checkout registrations' => ['tickets.show.registrations'],
        ];
    }

    #[DataProvider('registrationTicketRoutes')]
    public function test_registration_ticket_renders_an_unescaped_svg_with_its_original_size_and_brand_colour(string $route): void
    {
        $checkout = $this->publicCheckout();
        $registration = $checkout->registrations()->sole();
        $registration->update(['asigned' => true]);

        $parameters = $route === 'tickets.show'
            ? [$registration, $registration->unique_id]
            : [$checkout, $checkout->token];

        $this->get(route($route, $parameters))->assertOk()->assertSeeHtml('<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100"')->assertSeeHtml('fill="#1c776b"')
            ->assertSee($registration->unique_id);
    }
}
