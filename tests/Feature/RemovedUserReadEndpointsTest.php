<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

pest()->extend(TestCase::class);

test('user read endpoints are not available', function (string $url): void {
    $this->getJson($url)->assertNotFound();

    foreach (['admin', 'superadmin', 'staff'] as $role) {
        Sanctum::actingAs(User::factory()->create(['role' => $role]));

        $this->getJson($url)->assertNotFound();
    }
})->with('removedEndpoints');

test('user read routes are removed', function (string $url): void {
    expect(fn () => $this->app->make(Router::class)->getRoutes()->match(Request::create($url, 'GET')))->toThrow(NotFoundHttpException::class);
})->with('removedEndpoints');

dataset('removedEndpoints', function (): array {
    return [
        'product registrations' => ['/api/v1/registrations/1?q=Test'],
        'campaign registrations' => ['/api/v1/registrations/campaign/1?mode=presencial'],
        'campaign user lookup' => ['/api/v1/campaigns/1/user?email=test@example.test'],
    ];
});
