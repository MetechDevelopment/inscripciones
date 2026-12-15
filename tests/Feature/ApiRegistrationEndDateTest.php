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

class ApiRegistrationEndDateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->removeLegacyCheckoutProductColumn();

        $this->withHeaders([
            'User-Agent' => 'Registration test browser',
            'Referer' => 'https://events.example.test/form',
        ]);
    }

    #[DataProvider('registrationDates')]
    public function test_registration_checks_the_product_end_date(string $endpoint, bool $singleProduct, int $seconds): void
    {
        $this->travelTo(now()->startOfSecond());
        Notification::fake();
        Event::fake([CheckoutCreated::class]);
        Sanctum::actingAs(User::factory()->create(['role' => 'staff']));
        $user = User::factory()->create(['role' => 'customer']);
        $campaign = $this->campaign();
        $product = $this->product($campaign, $seconds);
        $payload = ['user_id' => $user->id];
        $payload[$singleProduct ? 'product_id' : 'products'] = $singleProduct ? $product->public_id : [$product->public_id];

        if ($endpoint === '/api/v1/registration') {
            $this->authenticateCampaign($campaign);
            $payload = array_merge($payload, [
                'name' => $user->name,
                'last_name' => 'Test',
                'email' => $user->email,
            ]);
            unset($payload['user_id']);
        }

        $response = $this->postJson($endpoint, $payload);

        if ($endpoint === '/api/v1/trackit/registration') {
            $response->assertNotFound();
            $this->assertDatabaseCount('checkouts', 0);
            $this->assertDatabaseCount('registrations', 0);
            Notification::assertNothingSent();

            return;
        }

        if ($seconds < 0) {
            $response->assertUnprocessable()->assertJsonValidationErrors(['products.0']);
            $this->assertDatabaseCount('checkouts', 0);
            $this->assertDatabaseCount('registrations', 0);
            Notification::assertNothingSent();
        } else {
            $response->assertOk()->assertContent('');
            $this->assertSame(1, $user->registrations()->count());
        }
    }

    #[DataProvider('batchEndpoints')]
    public function test_one_expired_product_rejects_the_entire_batch(string $endpoint): void
    {
        $this->travelTo(now()->startOfSecond());
        Notification::fake();
        Event::fake([CheckoutCreated::class]);
        Sanctum::actingAs(User::factory()->create(['role' => 'staff']));
        $user = User::factory()->create(['role' => 'customer']);
        $campaign = $this->campaign();
        $open = $this->product($campaign, 60);
        $expired = $this->product($campaign, -1);

        if ($endpoint === '/api/v1/registration') {
            $this->authenticateCampaign($campaign);
        }

        $response = $this->postJson($endpoint, [
            'user_id' => $user->id,
            'name' => $user->name,
            'last_name' => 'Test',
            'email' => $user->email,
            'products' => [$open->public_id, $expired->public_id],
        ]);

        if ($endpoint === '/api/v1/registration') {
            $response->assertUnprocessable()->assertJsonValidationErrors(['products.1']);
        } else {
            $response->assertNotFound();
        }

        $this->assertDatabaseCount('checkouts', 0);
        $this->assertDatabaseCount('registrations', 0);
        Notification::assertNothingSent();
    }

    public static function registrationDates(): array
    {
        $cases = [];
        foreach ([
            'normal' => ['/api/v1/registration', false],
            'trackit' => ['/api/v1/trackit/registration', false],
            'trackit product_id' => ['/api/v1/trackit/registration', true],
        ] as $name => [$endpoint, $singleProduct]) {
            foreach (['expired' => -1, 'exactly now' => 0, 'future' => 1] as $date => $seconds) {
                $cases[$name.' '.$date] = [$endpoint, $singleProduct, $seconds];
            }
        }

        return $cases;
    }

    public static function batchEndpoints(): array
    {
        return [['/api/v1/registration'], ['/api/v1/trackit/registration']];
    }

    private function authenticateCampaign(Campaign $campaign): void
    {
        $token = $campaign->plainTextRegistrationToken;
        $this->assertNotNull($token);
        $this->withToken($token);
    }

    private function campaign(): Campaign
    {
        return Campaign::query()->create([
            'name' => 'End date test event',
            'folder' => 'luxury',
            'partner_id' => DB::table('partners')->where('slug', 'expansion')->value('id'),
            'mailer' => 'array',
            'from_address' => 'events@example.test',
            'from_name' => 'Test event',
            'url' => 'https://example.test',
            'short_name' => 'Test',
            'conditions' => 'Test conditions',
            'legal' => 'Test legal',
        ]);
    }

    private function product(Campaign $campaign, int $seconds): Product
    {
        return Product::query()->create([
            'campaign_id' => $campaign->id,
            'product_id' => (string) Str::uuid(),
            'url' => 'https://events.example.test',
            'name' => 'End date test product',
            'price' => 0,
            'start_date' => now()->subDay(),
            'end_date' => now()->addSeconds($seconds),
            'max_quantity' => 0,
        ]);
    }
}
