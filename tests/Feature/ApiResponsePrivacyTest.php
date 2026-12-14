<?php

namespace Tests\Feature;

use App\Models\Checkout;
use App\Models\Product;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ApiResponsePrivacyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeaders([
            'User-Agent' => 'Trackit test browser',
            'Referer' => 'https://trackit.expomark.es/login',
        ]);
    }

    public function test_login_returns_only_status_and_a_usable_token_and_revokes_old_tokens(): void
    {
        $user = User::factory()->create(['role' => 'staff', 'last_name' => 'Private']);
        $oldToken = $user->createToken('old');
        $this->registration($user);

        $response = $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertOk()->assertHeader('Content-Type', 'application/json');
        $token = $response->json('access_token');

        $this->assertIsString($token);
        $this->assertNotSame('', $token);
        $response->assertExactJson(['status' => 'OK', 'access_token' => $token]);
        $this->assertFalse($user->tokens()->whereKey($oldToken->accessToken->id)->exists());
        $this->assertSame(1, $user->tokens()->count());
        $this->withToken($token)->getJson('/api/v1/products')->assertOk();
    }

    public function test_login_validation_and_invalid_credentials_return_laravel_errors(): void
    {
        $user = User::factory()->create(['role' => 'staff']);

        foreach ([
            [],
            ['email' => $user->email, 'password' => 'incorrect'],
            ['email' => 'missing@example.test', 'password' => 'password'],
        ] as $payload) {
            $this->postJson('/api/v1/login', $payload)
                ->assertUnprocessable()->assertHeader('Content-Type', 'application/json')->assertJsonStructure(['message', 'errors']);
        }

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_login_credentials_errors_do_not_disclose_whether_an_account_exists(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $customer = User::factory()->create(['role' => 'customer']);
        $existingToken = $staff->createToken('existing');

        foreach ([
            ['email' => $staff->email, 'password' => 'incorrect'],
            ['email' => 'missing@example.test', 'password' => 'password'],
            ['email' => $customer->email, 'password' => 'password'],
        ] as $payload) {
            $this->postJson('/api/v1/login', $payload)->assertUnprocessable()->assertExactJson([
                'message' => 'The provided credentials are incorrect.',
                'errors' => ['email' => ['The provided credentials are incorrect.']],
            ]);
        }

        $this->assertTrue($staff->tokens()->whereKey($existingToken->accessToken->id)->exists());
        $this->assertSame(1, $staff->tokens()->count());
        $this->assertSame(0, $customer->tokens()->count());
    }

    public function test_login_validation_identifies_missing_fields_without_json_accept(): void
    {
        $this->post('/api/v1/login', [])->assertUnprocessable()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonValidationErrors(['email', 'password'])
            ->assertJsonStructure(['message', 'errors']);
    }

    public function test_internal_login_errors_return_only_ko_even_with_debug_enabled(): void
    {
        $user = User::factory()->create(['role' => 'staff']);
        config(['app.debug' => true]);
        Hash::shouldReceive('check')->once()->andThrow(new RuntimeException('Private authentication details'));

        $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertStatus(500)->assertContent('"KO"');
    }

    #[DataProvider('verificationTargets')]
    public function test_verification_preserves_state_changes_and_duplicate_guards_without_returning_user_data(
        string $role,
        bool $byCheckout,
        bool $byCampaign
    ): void {
        $registration = $this->registration();
        Sanctum::actingAs(User::factory()->create(['role' => $role]));
        $uniqueId = $byCheckout ? $registration->checkout->token : $registration->unique_id;
        $payload = $byCampaign
            ? ['campaign_id' => $registration->product->campaign_id]
            : ['product_id' => $registration->product_id];
        $url = '/api/v1/verify/'.$uniqueId;

        $this->postJson($url, $payload)
            ->assertOk()->assertHeader('Content-Type', 'application/json')->assertContent('"OK"');
        $this->assertSame('verified', $registration->fresh()->status);
        $this->assertSame('verified', $registration->checkout->fresh()->status);

        $this->postJson($url, $payload)->assertUnprocessable()
            ->assertJsonValidationErrors(['unique_id'])
            ->assertJsonPath('errors.unique_id.0', 'Acceso realizado anteriormente');
        $this->postJson($url, $payload + ['allow-duplicates' => true])->assertOk()->assertContent('"OK"');
    }

    public static function verificationTargets(): array
    {
        $cases = [];
        foreach (['admin', 'superadmin', 'staff'] as $role) {
            foreach ([false, true] as $byCheckout) {
                foreach ([false, true] as $byCampaign) {
                    $cases[$role.' checkout '.(int) $byCheckout.' campaign '.(int) $byCampaign] = [
                        $role, $byCheckout, $byCampaign,
                    ];
                }
            }
        }

        return $cases;
    }

    public function test_verification_requires_authentication_and_an_allowed_role(): void
    {
        $registration = $this->registration();
        $url = '/api/v1/verify/'.$registration->unique_id;
        $payload = ['product_id' => $registration->product_id];

        $this->postJson($url, $payload)->assertUnauthorized()->assertContent('"KO"');
        foreach (['financial', 'customer'] as $role) {
            Sanctum::actingAs(User::factory()->create(['role' => $role]));
            $this->postJson($url, $payload)->assertUnauthorized()->assertContent('"KO"');
        }

        $this->assertSame('paid', $registration->fresh()->status);
        $this->assertSame('paid', $registration->checkout->fresh()->status);
    }

    public function test_invalid_verification_requests_return_laravel_errors(): void
    {
        $registration = $this->registration();
        Sanctum::actingAs(User::factory()->create(['role' => 'staff']));

        $this->postJson('/api/v1/verify/'.$registration->unique_id, [])
            ->assertUnprocessable()->assertJsonStructure(['message', 'errors']);
        $this->postJson('/api/v1/verify/unknown', ['product_id' => $registration->product_id])
            ->assertUnprocessable()->assertExactJson([
                'message' => 'Registro no existente.',
                'errors' => ['unique_id' => ['Registro no existente.']],
            ]);

        $this->assertSame('paid', $registration->fresh()->status);
    }

    public function test_verification_lookup_failure_is_not_exposed_as_a_validation_error(): void
    {
        $registration = $this->registration();
        Sanctum::actingAs(User::factory()->create(['role' => 'staff']));
        config(['app.debug' => true]);
        Registration::retrieved(function (): void {
            throw new RuntimeException('Private lookup details including SQL');
        });

        $this->postJson('/api/v1/verify/'.$registration->unique_id, [
            'product_id' => $registration->product_id,
        ])->assertStatus(500)->assertContent('"KO"');

        $this->assertDatabaseHas('registrations', ['id' => $registration->id, 'status' => 'paid']);
    }

    public function test_internal_verification_errors_return_only_ko_even_with_debug_enabled(): void
    {
        $registration = $this->registration();
        Sanctum::actingAs(User::factory()->create(['role' => 'staff']));
        config(['app.debug' => true]);
        Registration::saving(function (): void {
            throw new RuntimeException('Private registration details');
        });

        $this->postJson('/api/v1/verify/'.$registration->unique_id, [
            'product_id' => $registration->product_id,
        ])->assertStatus(500)->assertContent('"KO"');

        $this->assertSame('paid', $registration->fresh()->status);
    }

    public function test_login_and_verification_rate_limits_preserve_status_and_retry_headers(): void
    {
        foreach (['/api/v1/login', '/api/v1/verify/unknown'] as $index => $endpoint) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.($index + 10)]);
            if ($index === 1) {
                Sanctum::actingAs(User::factory()->create(['role' => 'staff']));
            }
            for ($attempt = 0; $attempt < 30; $attempt++) {
                $this->postJson($endpoint, [])->assertUnprocessable()->assertJsonStructure(['message', 'errors']);
            }

            $this->postJson($endpoint, [])
                ->assertStatus(429)->assertHeader('Retry-After')->assertContent('"KO"');
        }
    }

    public function test_trackit_registration_is_removed_for_anonymous_and_authenticated_requests(): void
    {
        $this->postJson('/api/v1/trackit/registration', [])->assertNotFound();
        Sanctum::actingAs(User::factory()->create(['role' => 'staff']));
        $this->postJson('/api/v1/trackit/registration', [
            'user_id' => 999,
            'products' => [999],
        ])->assertNotFound();

        $this->assertDatabaseCount('registrations', 0);
        $this->assertDatabaseCount('checkouts', 0);
    }

    private function registration(?User $user = null): Registration
    {
        $campaignId = DB::table('campaigns')->insertGetId([
            'name' => 'Privacy test event',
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
        $product = Product::create([
            'campaign_id' => $campaignId,
            'product_id' => (string) Str::uuid(),
            'name' => 'Privacy test product',
            'price' => 0,
            'start_date' => now()->subDay(),
            'end_date' => now()->addDay(),
            'max_quantity' => 0,
        ]);
        $user ??= User::factory()->create(['role' => 'customer', 'last_name' => 'Private']);
        $checkout = Checkout::create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'amount' => 0,
            'method' => 'test',
            'token' => (string) Str::uuid(),
            'status' => 'paid',
        ]);

        return $user->registrations()->create([
            'product_id' => $product->id,
            'checkout_id' => $checkout->id,
            'status' => 'paid',
        ]);
    }
}
