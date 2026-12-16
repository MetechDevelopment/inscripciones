<?php

namespace Tests\Feature;

use App\Http\Middleware\RequireCheckoutAccess;
use App\Models\Campaign;
use App\Models\Checkout;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as IlluminateRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

abstract class GetRoutesShadowTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var array{
     *     admin: User,
     *     apiUser: User,
     *     campaign: Campaign,
     *     checkout: Checkout,
     *     invoice: Invoice,
     *     partner: Partner,
     *     product: Product,
     *     registration: Registration,
     *     user: User
     * }
     */
    protected array $fixtures;

    protected function shouldSkipRoute(IlluminateRoute $route): bool
    {
        return str_starts_with($route->uri(), '_ignition/')
            || $this->isLivewireComponentAssetRoute($route);
    }

    protected function isLivewireComponentAssetRoute(IlluminateRoute $route): bool
    {
        if (! str_starts_with($route->uri(), 'livewire-')) {
            return false;
        }

        return str_contains($route->uri(), '/{component}.js')
            || str_contains($route->uri(), '/{component}.css')
            || str_contains($route->uri(), '/{component}.global.css');
    }

    protected function buildUri(IlluminateRoute $route): string
    {
        $uri = $route->uri();

        $uri = preg_replace_callback('/\{([^}]+)}/', function (array $matches) use ($route): string {
            $parameter = trim(str_replace('?', '', $matches[1]));

            return $this->routeParameterValue($route, $parameter);
        }, $uri);

        $resolved = '/'.ltrim((string) $uri, '/');

        if (in_array(RequireCheckoutAccess::class, $route->gatherMiddleware(), true)) {
            $separator = str_contains($resolved, '?') ? '&' : '?';
            $resolved .= $separator.'t='.$this->fixtures['checkout']->token;
        }

        return $resolved;
    }

    protected function routeParameterValue(IlluminateRoute $route, string $parameter): string
    {
        if ($route->getName() === 'verification.verify') {
            return match ($parameter) {
                'id' => (string) $this->fixtures['admin']->getKey(),
                'hash' => sha1((string) $this->fixtures['admin']->getEmailForVerification()),
                default => '1',
            };
        }

        if ($route->bindingFieldFor($parameter) === 'public_id') {
            return (string) $this->fixtures[$parameter]->getAttribute('public_id');
        }

        return match ($parameter) {
            'campaign' => (string) $this->fixtures['campaign']->getRouteKey(),
            'checkout' => (string) $this->fixtures['checkout']->getRouteKey(),
            'invoice' => (string) $this->fixtures['invoice']->getRouteKey(),
            'partner' => (string) $this->fixtures['partner']->getRouteKey(),
            'product' => (string) $this->fixtures['product']->getRouteKey(),
            'registration' => (string) $this->fixtures['registration']->getRouteKey(),
            'user' => (string) $this->fixtures['user']->getRouteKey(),
            'token' => (string) $this->fixtures['checkout']->token,
            'uniqueId', 'id' => (string) $this->fixtures['registration']->unique_id,
            'filename' => 'preview.txt',
            default => '1',
        };
    }

    /** @return TestResponse<Response> */
    protected function hitRoute(IlluminateRoute $route, string $uri): TestResponse
    {
        $request = $this->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test']);
        $middleware = $route->gatherMiddleware();

        if ($this->usesSanctum($middleware)) {
            Sanctum::actingAs($this->fixtures['apiUser']);

            return $request->getJson($uri);
        }

        if ($this->requiresWebAuth($middleware)) {
            $request = $request->actingAsWebUser($this->fixtures['admin']);
        }

        if ($this->isApiRoute($route)) {
            return $request->getJson($uri);
        }

        return $request->get($uri);
    }

    /**
     * @param  array<int, string>  $middleware
     */
    protected function usesSanctum(array $middleware): bool
    {
        foreach ($middleware as $entry) {
            if (str_contains($entry, 'sanctum')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, string>  $middleware
     */
    protected function requiresWebAuth(array $middleware): bool
    {
        foreach ($middleware as $entry) {
            if ($entry === 'auth' || str_starts_with($entry, 'auth:') || str_contains($entry, 'Authenticate')) {
                return true;
            }
        }

        return false;
    }

    protected function isApiRoute(IlluminateRoute $route): bool
    {
        return str_starts_with($route->uri(), 'api/');
    }

    /**
     * @return array{
     *     admin: User,
     *     apiUser: User,
     *     campaign: Campaign,
     *     checkout: Checkout,
     *     invoice: Invoice,
     *     partner: Partner,
     *     product: Product,
     *     registration: Registration,
     *     user: User
     * }
     */
    protected function createFixtures(): array
    {
        $client = Client::query()->create([
            'name' => 'Unidad Editorial',
            'slug' => 'unidadeditorial',
        ]);

        $now = now();

        $partnerId = DB::table('partners')->insertGetId([
            'name' => 'Expansion',
            'image' => 'logo.svg',
            'merchant_code' => '999008881',
            'merchant_key' => 'testkey',
            'corporation' => 'UE',
            'legal' => 'Legal text',
            'slug' => 'expansion',
            'privacy' => 'Privacy text',
            'legal_name' => 'Unidad Editorial SA',
            'bank_name' => 'Bank',
            'bank_account' => '12345678',
            'iban' => 'ES7620770024003102575766',
            'bic' => 'CAHMESMMXXX',
            'cookies' => null,
            'client_id' => $client->id,
            'url' => 'expansion.com.test',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $partner = Partner::query()->findOrFail($partnerId);

        $campaignId = DB::table('campaigns')->insertGetId([
            'public_id' => strtolower((string) Str::ulid()),
            'name' => 'Campaign',
            'folder' => 'campaign',
            'image' => null,
            'partner_id' => $partner->id,
            'mailer' => 'smtp',
            'from_address' => 'noreply@example.com',
            'from_name' => 'Campaign',
            'url' => 'https://inscripciones.expansion.com.test',
            'short_name' => 'CMP',
            'conditions' => 'Condiciones',
            'legal' => 'Legal',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $campaign = Campaign::query()->findOrFail($campaignId);

        $product = Product::query()->create([
            'product_id' => 'SKU-SHADOW',
            'name' => 'Evento Smoke',
            'description' => 'Desc',
            'price' => 120,
            'mode' => 'presencial',
            'place' => 'Madrid',
            'start_date' => now()->addDays(5),
            'end_date' => now()->addDays(6),
            'campaign_id' => $campaign->id,
            'first_action' => null,
            'max_quantity' => 0,
        ]);

        /** @var User $admin */
        $admin = User::factory()->create([
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        /** @var User $apiUser */
        $apiUser = User::factory()->create([
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        /** @var User $user */
        $user = User::factory()->create([
            'role' => 'customer',
            'email_verified_at' => now(),
        ]);

        $checkout = Checkout::query()->create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'amount' => 120,
            'quantity' => 1,
            'method' => 'card',
            'token' => 'shadow-checkout-token',
            'status' => 'accepted',
            'tpv' => null,
        ]);

        $registration = Registration::query()->create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'checkout_id' => $checkout->id,
            'status' => 'new',
            'type' => 'asistente',
            'metadata' => [],
            'promo' => null,
            'asigned' => false,
        ]);

        $addressId = DB::table('addresses')->insertGetId([
            'public_id' => strtolower((string) Str::ulid()),
            'name' => 'Fiscal Name',
            'tax_type' => 'NIF',
            'tax_id' => '12345678Z',
            'street' => 'Calle Test',
            'street_number' => '10',
            'zip' => '28001',
            'city' => 'Madrid',
            'country' => 'ES',
            'state' => 'Madrid',
            'user_id' => $user->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $invoice = Invoice::query()->create([
            'checkout_id' => $checkout->id,
            'address_id' => $addressId,
        ]);

        return [
            'admin' => $admin,
            'apiUser' => $apiUser,
            'campaign' => $campaign,
            'checkout' => $checkout,
            'invoice' => $invoice,
            'partner' => $partner,
            'product' => $product,
            'registration' => $registration,
            'user' => $user,
        ];
    }
}

pest()->extend(GetRoutesShadowTest::class);

test('all get routes do not return server errors', function (): void {
    Notification::fake();
    $this->fixtures = $this->createFixtures();

    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn (IlluminateRoute $route): bool => in_array('GET', $route->methods(), true))
        ->reject(fn (IlluminateRoute $route): bool => $this->shouldSkipRoute($route))
        ->values();

    $failures = [];

    /** @var IlluminateRoute $route */
    foreach ($routes as $route) {
        $uri = $this->buildUri($route);
        $response = $this->hitRoute($route, $uri);
        $status = $response->getStatusCode();

        if ($status >= Response::HTTP_INTERNAL_SERVER_ERROR) {
            $failures[] = sprintf(
                '[%s] %s (%s) -> %d',
                implode('|', $route->methods()),
                $route->uri(),
                $route->getName() ?? 'unnamed',
                $status
            );
        }
    }

    $this->assertSame([], $failures, "GET shadow test found server errors:\n".implode("\n", $failures));
});
