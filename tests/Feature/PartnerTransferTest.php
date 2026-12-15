<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PartnerTransferTest extends TestCase
{
    #[DataProvider('retiredEndpoints')]
    public function test_former_cross_domain_endpoints_are_not_available(string $method, string $path): void
    {
        $this->call($method, $path)->assertNotFound();
    }

    public function test_transfer_route_names_are_no_longer_registered(): void
    {
        foreach (['prepare', 'authorize-page', 'authorize', 'receive', 'complete'] as $name) {
            $this->assertFalse(Route::has('cabeceras.'.$name));
        }
        $this->assertTrue(Route::has('partners.switch'));
    }

    public static function retiredEndpoints(): array
    {
        return [
            ['GET', '/cabeceras/prepare'],
            ['GET', '/cabeceras/authorize'],
            ['POST', '/cabeceras/authorize'],
            ['GET', '/cabeceras/receive'],
            ['POST', '/cabeceras/complete'],
        ];
    }
}
