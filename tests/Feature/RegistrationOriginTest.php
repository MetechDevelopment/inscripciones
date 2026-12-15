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
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RegistrationOriginTest extends TestCase
{
    private Campaign $campaign;

    protected function setUp(): void
    {
        parent::setUp();

        $this->removeLegacyCheckoutProductColumn();

        $this->campaign = $this->createCampaign();
        $token = $this->campaign->plainTextRegistrationToken;
        $this->assertNotNull($token);
        $this->withToken($token);

        Notification::fake();
        Event::fake([CheckoutCreated::class]);
    }

    #[DataProvider('matchingOrigins')]
    public function test_registration_accepts_the_exact_product_origin(string $productUrl, string $referer): void
    {
        $product = $this->product($productUrl);

        $this->postJson('/api/v1/registration', $this->payload([$product->public_id]), [
            'User-Agent' => 'Registration browser',
            'Referer' => $referer,
        ])->assertOk()->assertContent('');

        $user = User::query()->where('email', 'origin@example.test')->firstOrFail();
        $this->assertSame(1, $user->registrations()->count());
        $this->assertSame($product->id, $user->registrations()->sole()->product_id);
        Notification::assertSentTo($user, \App\Notifications\CheckoutCreated::class);
    }

    public static function matchingOrigins(): array
    {
        return [
            ['https://events.example.test/edition/', 'https://events.example.test'],
            ['https://events.example.test', 'https://events.example.test/form?step=2'],
            ['https://EVENTS.EXAMPLE.TEST', 'https://events.example.test:443/form'],
            ['http://events.example.test', 'http://events.example.test:80/form'],
            ['https://events.example.test:8443', 'https://events.example.test:8443/form'],
        ];
    }

    #[DataProvider('blockedHeaders')]
    public function test_registration_rejects_missing_headers_and_non_matching_origins_without_side_effects(
        ?string $referer,
        ?string $userAgent
    ): void {
        $product = $this->product();

        $this->postJson('/api/v1/registration', $this->payload([$product->public_id]) + [
            'referer' => $product->url,
        ], [
            'User-Agent' => $userAgent,
            'Referer' => $referer,
            'Origin' => $product->url,
        ])->assertForbidden()->assertExactJson(['message' => 'No tienes permiso para realizar esta operación.']);

        $this->assertNoRegistration();
    }

    public static function blockedHeaders(): array
    {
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
    }

    #[DataProvider('invalidProductUrls')]
    public function test_registration_fails_closed_when_the_product_url_is_missing_or_invalid(?string $url): void
    {
        $product = $this->product($url);

        $this->postJson('/api/v1/registration', $this->payload([$product->public_id]), [
            'User-Agent' => 'Registration browser',
            'Referer' => 'https://events.example.test/form',
        ])->assertForbidden()->assertExactJson(['message' => 'No tienes permiso para realizar esta operación.']);

        $this->assertNoRegistration();
    }

    public static function invalidProductUrls(): array
    {
        return [
            [null],
            [''],
            ['not a URL'],
            ['//events.example.test'],
            ['ftp://events.example.test'],
            ['https://user@events.example.test'],
        ];
    }

    public function test_every_product_in_a_batch_must_match_the_referer(): void
    {
        $first = $this->product();
        $second = $this->product('https://another.example.test');
        $user = User::factory()->create(['email' => 'origin@example.test', 'role' => 'customer']);
        $original = $user->fresh()->getAttributes();

        $this->postJson('/api/v1/registration', $this->payload([$first->public_id, $second->public_id]), [
            'User-Agent' => 'Registration browser',
            'Referer' => 'https://events.example.test/form',
        ])->assertForbidden()->assertExactJson(['message' => 'No tienes permiso para realizar esta operación.']);

        $this->assertSame($original, $user->fresh()->getAttributes());
        $this->assertDatabaseCount('registrations', 0);
        $this->assertDatabaseCount('checkouts', 0);
        Notification::assertNothingSent();
        Event::assertNotDispatched(CheckoutCreated::class);
    }

    public function test_a_url_from_another_product_is_not_an_allowed_fallback(): void
    {
        $first = $this->product();
        $this->product('https://another.example.test', $this->createCampaign());

        $this->postJson('/api/v1/registration', $this->payload([$first->public_id]), [
            'User-Agent' => 'Registration browser',
            'Referer' => 'https://another.example.test/form',
        ])->assertForbidden()->assertExactJson(['message' => 'No tienes permiso para realizar esta operación.']);

        $this->assertNoRegistration();
    }

    public function test_multiple_products_on_the_same_origin_can_be_registered_together(): void
    {
        $first = $this->product();
        $second = $this->product('https://events.example.test/edition/');

        $this->postJson('/api/v1/registration', $this->payload([$first->public_id, $second->public_id]), [
            'User-Agent' => 'Registration browser',
            'Referer' => 'https://events.example.test/form',
        ])->assertOk()->assertContent('');

        $this->assertDatabaseCount('registrations', 2);
        $this->assertDatabaseCount('checkouts', 1);
    }

    public function test_public_product_details_and_filtered_counts_are_removed_even_with_a_token(): void
    {
        $this->withoutToken();
        $product = $this->product();

        foreach (['', '?filter[user_id]=1', '?filter[metadata]=user_id,1'] as $query) {
            $this->getJson('/api/v1/products/'.$product->public_id.$query)
                ->assertNotFound()->assertJsonMissingPath('product')->assertJsonMissingPath('registrations');
        }

        Sanctum::actingAs(User::factory()->create(['role' => 'staff']));
        $this->getJson('/api/v1/products/'.$product->public_id)->assertNotFound();
        $this->getJson('/api/v1/products')->assertOk();
    }

    private function assertNoRegistration(): void
    {
        $this->assertDatabaseMissing('users', ['email' => 'origin@example.test']);
        $this->assertDatabaseCount('registrations', 0);
        $this->assertDatabaseCount('checkouts', 0);
        Notification::assertNothingSent();
        Event::assertNotDispatched(CheckoutCreated::class);
    }

    private function payload(array $products): array
    {
        return [
            'name' => 'Origin',
            'last_name' => 'Test',
            'email' => 'origin@example.test',
            'products' => $products,
        ];
    }

    private function createCampaign(): Campaign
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

    private function product(?string $url = 'https://events.example.test', ?Campaign $campaign = null): Product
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
