<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class RemovedUserReadEndpointsTest extends TestCase
{
    #[DataProvider('removedEndpoints')]
    public function test_user_read_endpoints_are_not_available(string $url): void
    {
        $this->getJson($url)->assertNotFound();

        foreach (['admin', 'superadmin', 'staff'] as $role) {
            Sanctum::actingAs(User::factory()->create(['role' => $role]));

            $this->getJson($url)->assertNotFound();
        }
    }

    #[DataProvider('removedEndpoints')]
    public function test_user_read_routes_are_removed(string $url): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->app->make(Router::class)->getRoutes()->match(Request::create($url, 'GET'));
    }

    public static function removedEndpoints(): array
    {
        return [
            'product registrations' => ['/api/v1/registrations/1?q=Test'],
            'campaign registrations' => ['/api/v1/registrations/campaign/1?mode=presencial'],
            'campaign user lookup' => ['/api/v1/campaigns/1/user?email=test@example.test'],
        ];
    }
}
