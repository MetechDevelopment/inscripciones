<?php

namespace Tests\Feature;

use App\Models\Checkout;
use App\Models\Product;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiRegistrationEndDateTest extends TestCase
{
    /**
     * @dataProvider registrationDates
     */
    public function test_registration_checks_the_product_end_date(string $endpoint, bool $singleProduct, int $seconds): void
    {
        $this->travelTo(now()->startOfSecond());
        Notification::fake();
        Event::fake([\App\Events\CheckoutCreated::class]);
        Sanctum::actingAs(User::factory()->create(['role' => 'staff']));
        $user = User::factory()->create(['role' => 'customer']);
        $product = $this->product($seconds);
        $payload = ['user_id' => $user->id];
        $payload[$singleProduct ? 'product_id' : 'products'] = $singleProduct ? $product->id : [$product->id];

        if ($endpoint === '/api/v1/registration') {
            $payload = array_merge($payload, [
                'name' => $user->name,
                'last_name' => 'Test',
                'email' => $user->email,
            ]);
            unset($payload['user_id']);
        } elseif ($seconds >= 0) {
            // Trackit still creates checkouts without the required product_id column.
            unset($payload['user_id']);
        }

        $response = $this->postJson($endpoint, $payload);

        if ($seconds < 0) {
            $response->assertUnprocessable();
            if ($endpoint === '/api/v1/registration') {
                $response->assertContent('"KO"');
            } else {
                $response->assertJsonValidationErrors('products.0');
                $this->assertSame('No se puede registrar en un evento que ya ha finalizado.', $response->json('errors')['products.0'][0]);
            }
            $this->assertSame(0, Checkout::count());
            $this->assertSame(0, Registration::count());
            Notification::assertNothingSent();
        } elseif ($endpoint === '/api/v1/registration') {
            $response->assertOk()->assertContent('"OK"');
            $this->assertSame(1, $user->registrations()->count());
        } else {
            $response->assertUnprocessable()->assertJsonValidationErrors('user_id')
                ->assertJsonMissingValidationErrors(['products', 'products.0']);
            $this->assertTrue((new \App\Rules\ProductNotEnded)->passes('products.0', $product->id));
        }
    }

    /**
     * @dataProvider batchEndpoints
     */
    public function test_one_expired_product_rejects_the_entire_batch(string $endpoint): void
    {
        $this->travelTo(now()->startOfSecond());
        Notification::fake();
        Event::fake([\App\Events\CheckoutCreated::class]);
        Sanctum::actingAs(User::factory()->create(['role' => 'staff']));
        $user = User::factory()->create(['role' => 'customer']);
        $open = $this->product(60);
        $expired = $this->product(-1);

        $response = $this->postJson($endpoint, [
            'user_id' => $user->id,
            'name' => $user->name,
            'last_name' => 'Test',
            'email' => $user->email,
            'products' => [$open->id, $expired->id],
        ])->assertUnprocessable();

        if ($endpoint === '/api/v1/registration') {
            $response->assertContent('"KO"');
        } else {
            $response->assertJsonValidationErrors('products.1');
        }

        $this->assertSame(0, Checkout::count());
        $this->assertSame(0, Registration::count());
        Notification::assertNothingSent();
    }

    /**
     * @dataProvider automaticActions
     */
    public function test_successful_registration_returns_only_ok(?string $action): void
    {
        Notification::fake();
        Event::fake([\App\Events\CheckoutCreated::class]);
        $user = User::factory()->create(['role' => 'customer']);
        $product = $this->product(3600);
        $product->update(['first_action' => $action]);

        $this->postJson('/api/v1/registration', [
            'name' => $user->name,
            'last_name' => 'Test',
            'email' => $user->email,
            'products' => [$product->id],
        ])->assertOk()->assertHeader('Content-Type', 'application/json')->assertContent('"OK"');

        $this->assertDatabaseHas('registrations', ['user_id' => $user->id, 'product_id' => $product->id]);
        if ($action === 'pay') {
            $this->assertSame('paid', $user->checkouts()->sole()->status);
            Notification::assertSentTo($user, \App\Notifications\CheckoutPaid::class);
        } else {
            Event::assertDispatched(\App\Events\CheckoutCreated::class);
            Notification::assertSentTo($user, \App\Notifications\CheckoutCreated::class);
        }
    }

    public static function automaticActions(): array
    {
        return [
            'no automatic action' => [null],
            'automatic payment' => ['pay'],
        ];
    }

    public function test_internal_registration_failure_returns_only_ko(): void
    {
        $user = User::factory()->create(['role' => 'customer']);
        $product = $this->product(3600);
        Checkout::creating(function (): void {
            throw new \RuntimeException('Sensitive internal error details');
        });

        $this->postJson('/api/v1/registration', [
            'name' => $user->name,
            'last_name' => 'Test',
            'email' => $user->email,
            'products' => [$product->id],
        ])->assertStatus(500)->assertHeader('Content-Type', 'application/json')->assertContent('"KO"');
    }

    public function test_rate_limited_registration_returns_only_ko_with_retry_headers(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.123']);

        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this->postJson('/api/v1/registration', [])
                ->assertUnprocessable()->assertContent('"KO"');
        }

        $this->postJson('/api/v1/registration', [])
            ->assertStatus(429)->assertHeader('Retry-After')
            ->assertHeader('Content-Type', 'application/json')->assertContent('"KO"');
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

    private function product(int $seconds): Product
    {
        $campaignId = DB::table('campaigns')->insertGetId([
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
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Product::create([
            'campaign_id' => $campaignId,
            'product_id' => (string) Str::uuid(),
            'name' => 'End date test product',
            'price' => 0,
            'start_date' => now()->subDay(),
            'end_date' => now()->addSeconds($seconds),
            'max_quantity' => 0,
        ]);
    }
}
