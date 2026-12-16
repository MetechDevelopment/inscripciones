<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

pest()->extend(TestCase::class);

test('former cross domain endpoints are not available', function (string $method, string $path): void {
    $this->call($method, $path)->assertNotFound();
})->with('retiredEndpoints');

test('transfer route names are no longer registered', function (): void {
    foreach (['prepare', 'authorize-page', 'authorize', 'receive', 'complete'] as $name) {
        expect(Route::has('cabeceras.'.$name))->toBeFalse();
    }
    expect(Route::has('partners.switch'))->toBeTrue();
});

dataset('retiredEndpoints', function (): array {
    return [
        ['GET', '/cabeceras/prepare'],
        ['GET', '/cabeceras/authorize'],
        ['POST', '/cabeceras/authorize'],
        ['GET', '/cabeceras/receive'],
        ['POST', '/cabeceras/complete'],
    ];
});
