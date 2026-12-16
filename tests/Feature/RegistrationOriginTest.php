<?php

namespace Tests\Feature;

use App\Events\CheckoutCreated;
use App\Models\Campaign;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

abstract class RegistrationOriginTest extends TestCase
{
    protected Campaign $campaign;

    protected function assertNoRegistration(): void
    {
        $this->assertDatabaseMissing('users', ['email' => 'origin@example.test']);
        $this->assertDatabaseCount('registrations', 0);
        $this->assertDatabaseCount('checkouts', 0);
        Notification::assertNothingSent();
        Event::assertNotDispatched(CheckoutCreated::class);
    }

    /**
     * @param  list<string>  $products
     * @return array{name: string, last_name: string, email: string, products: list<string>}
     */
    protected function payload(array $products): array
    {
        return [
            'name' => 'Origin',
            'last_name' => 'Test',
            'email' => 'origin@example.test',
            'products' => $products,
        ];
    }

    protected function createCampaign(): Campaign
    {
        return Campaign::query()->create([
            'name' => 'Origin test event',
            'folder' => 'luxury',
            'partner_id' => DB::table('partners')->where('slug', 'expansion')->value('id'),
            'mailer' => 'array',
            'from_address' => 'events@example.test',
            'from_name' => 'Test event',
            'url' => 'https://campaign.example.test',
            'short_name' => 'Test',
            'conditions' => 'Test conditions',
            'legal' => 'Test legal',
        ]);
    }

    protected function product(?string $url = 'https://events.example.test', ?Campaign $campaign = null): Product
    {
        return Product::query()->create([
            'campaign_id' => ($campaign ?? $this->campaign)->id,
            'product_id' => (string) Str::uuid(),
            'url' => $url,
            'name' => 'Origin test product',
            'price' => 0,
            'start_date' => now()->subDay(),
            'end_date' => now()->addDay(),
            'max_quantity' => 0,
        ]);
    }
}

pest()->extend(RegistrationOriginTest::class);

beforeEach(function (): void {

    $this->removeLegacyCheckoutProductColumn();

    $this->campaign = $this->createCampaign();
    $token = $this->campaign->plainTextRegistrationToken;
    expect($token)->not->toBeNull();
    $this->withToken($token);

    Notification::fake();
    Event::fake([CheckoutCreated::class]);
});

test('registration accepts the exact product origin', function (string $productUrl, string $referer): void {
    $product = $this->product($productUrl);

    $this->postJson('/api/v1/registration', $this->payload([$product->public_id]), [
        'User-Agent' => 'Registration browser',
        'Referer' => $referer,
    ])->assertOk()->assertContent('');

    $user = User::query()->where('email', 'origin@example.test')->firstOrFail();
    expect($user->registrations()->count())->toBe(1)
        ->and($user->registrations()->sole()->product_id)->toBe($product->id);
    Notification::assertSentTo($user, \App\Notifications\CheckoutCreated::class);
})->with('matchingOrigins');

dataset('matchingOrigins', function (): array {
    return [
        ['https://events.example.test/edition/', 'https://events.example.test'],
        ['https://events.example.test', 'https://events.example.test/form?step=2'],
        ['https://EVENTS.EXAMPLE.TEST', 'https://events.example.test:443/form'],
        ['http://events.example.test', 'http://events.example.test:80/form'],
        ['https://events.example.test:8443', 'https://events.example.test:8443/form'],
    ];
});

test('registration rejects missing headers and non matching origins without side effects', function (?string $referer, ?string $userAgent): void {
    $product = $this->product();

    $this->postJson('/api/v1/registration', $this->payload([$product->public_id]) + [
        'referer' => $product->url,
    ], [
        'User-Agent' => $userAgent,
        'Referer' => $referer,
        'Origin' => $product->url,
    ])->assertForbidden()->assertExactJson(['message' => 'No tienes permiso para realizar esta operación.']);

    $this->assertNoRegistration();
})->with('blockedHeaders');

dataset('blockedHeaders', function (): array {
    $headers = [];
    foreach ([
        null,
        '',
        '   ',
        'not a URL',
        '//events.example.test/form',
        'https://another.example.test/form',
        'https://campaign.example.test/form',
        'https://sub.events.example.test/form',
        'https://events.example.test.evil.test/',
        'https://events.example.test@evil.test/',
        'https://user@events.example.test/',
        'https://user:password@events.example.test/',
        'http://events.example.test/form',
        'https://events.example.test:8443/',
        'https://events.example.test./',
        'https://inscripciones.expansion.com/',
    ] as $referer) {
        $headers[] = [$referer, 'Registration browser'];
    }

    foreach ([null, '', '   '] as $userAgent) {
        $headers[] = ['https://events.example.test/', $userAgent];
    }

    return $headers;
});

test('registration fails closed when the product url is missing or invalid', function (?string $url): void {
    $product = $this->product($url);

    $this->postJson('/api/v1/registration', $this->payload([$product->public_id]), [
        'User-Agent' => 'Registration browser',
        'Referer' => 'https://events.example.test/form',
    ])->assertForbidden()->assertExactJson(['message' => 'No tienes permiso para realizar esta operación.']);

    $this->assertNoRegistration();
})->with('invalidProductUrls');

dataset('invalidProductUrls', function (): array {
    return [
        [null],
        [''],
        ['not a URL'],
        ['//events.example.test'],
        ['ftp://events.example.test'],
        ['https://user@events.example.test'],
    ];
});

test('every product in a batch must match the referer', function (): void {
    $first = $this->product();
    $second = $this->product('https://another.example.test');
    $user = User::factory()->create(['email' => 'origin@example.test', 'role' => 'customer']);
    $original = $user->fresh()->getAttributes();

    $this->postJson('/api/v1/registration', $this->payload([$first->public_id, $second->public_id]), [
        'User-Agent' => 'Registration browser',
        'Referer' => 'https://events.example.test/form',
    ])->assertForbidden()->assertExactJson(['message' => 'No tienes permiso para realizar esta operación.']);

    expect($user->fresh()->getAttributes())->toBe($original);
    $this->assertDatabaseCount('registrations', 0);
    $this->assertDatabaseCount('checkouts', 0);
    Notification::assertNothingSent();
    Event::assertNotDispatched(CheckoutCreated::class);
});

test('a url from another product is not an allowed fallback', function (): void {
    $first = $this->product();
    $this->product('https://another.example.test', $this->createCampaign());

    $this->postJson('/api/v1/registration', $this->payload([$first->public_id]), [
        'User-Agent' => 'Registration browser',
        'Referer' => 'https://another.example.test/form',
    ])->assertForbidden()->assertExactJson(['message' => 'No tienes permiso para realizar esta operación.']);

    $this->assertNoRegistration();
});

test('multiple products on the same origin can be registered together', function (): void {
    $first = $this->product();
    $second = $this->product('https://events.example.test/edition/');

    $this->postJson('/api/v1/registration', $this->payload([$first->public_id, $second->public_id]), [
        'User-Agent' => 'Registration browser',
        'Referer' => 'https://events.example.test/form',
    ])->assertOk()->assertContent('');

    $this->assertDatabaseCount('registrations', 2);
    $this->assertDatabaseCount('checkouts', 1);
});

test('public product details and filtered counts are removed even with a token', function (): void {
    $this->withoutToken();
    $product = $this->product();

    foreach (['', '?filter[user_id]=1', '?filter[metadata]=user_id,1'] as $query) {
        $this->getJson('/api/v1/products/'.$product->public_id.$query)
            ->assertNotFound()->assertJsonMissingPath('product')->assertJsonMissingPath('registrations');
    }

    Sanctum::actingAs(User::factory()->create(['role' => 'staff']));
    $this->getJson('/api/v1/products/'.$product->public_id)->assertNotFound();
    $this->getJson('/api/v1/products')->assertOk();
});
