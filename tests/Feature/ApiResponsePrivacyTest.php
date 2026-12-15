<?php

namespace Tests\Feature;

use App\Models\Campaign;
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

    public function test_logout_revokes_only_the_current_token(): void
    {
        $user = User::factory()->create(['role' => 'staff']);
        $currentToken = $user->createToken('current');
        $otherToken = $user->createToken('other');

        $this->withToken($currentToken->plainTextToken)->postJson('/api/v1/logout')
            ->assertOk()->assertExactJson(['message' => 'User logged out successfully']);

        $this->assertFalse($user->tokens()->whereKey($currentToken->accessToken->id)->exists());
        $this->assertTrue($user->tokens()->whereKey($otherToken->accessToken->id)->exists());

        auth()->forgetGuards();
        $this->withToken($currentToken->plainTextToken)->getJson('/api/v1/products')->assertUnauthorized();

        auth()->forgetGuards();
        $this->withToken($otherToken->plainTextToken)->getJson('/api/v1/products')->assertOk();
    }

    public function test_public_identifiers_cannot_be_used_as_qr_credentials(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'staff']));
        $registration = $this->registration();
        $payload = ['product_id' => $registration->product->public_id];

        foreach ([$registration->public_id, $registration->checkout->public_id, $registration->user->public_id] as $publicId) {
            $this->postJson('/api/v1/verify/'.$publicId, $payload)
                ->assertUnprocessable()->assertJsonValidationErrors('unique_id');
        }
        $this->assertSame('paid', $registration->fresh()->status);
        $this->postJson('/api/v1/verify/'.$registration->unique_id, $payload)->assertOk()->assertContent('"OK"');
    }

    public function test_logout_requires_authentication(): void
    {
        $this->postJson('/api/v1/logout')->assertUnauthorized();
    }

    public function test_session_authenticated_api_logout_does_not_revoke_personal_access_tokens(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $token = $user->createToken('other');

        $this->actingAs($user, 'web')->postJson('/api/v1/logout')
            ->assertOk()->assertExactJson(['message' => 'User logged out successfully']);

        $this->assertTrue($user->tokens()->whereKey($token->accessToken->id)->exists());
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

    public function test_internal_login_errors_return_a_safe_message_even_with_debug_enabled(): void
    {
        $user = User::factory()->create(['role' => 'staff']);
        config(['app.debug' => true]);
        Hash::shouldReceive('check')->once()->andThrow(new RuntimeException('Private authentication details'));

        $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertInternalServerError()->assertExactJson(['message' => 'No se ha podido completar la operación.']);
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
            ? ['campaign_id' => $registration->product->campaign->public_id]
            : ['product_id' => $registration->product->public_id];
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

    public function test_catalogues_expose_only_public_ids_and_include_inactive_unfinished_products(): void
    {
        $this->freezeTime();
        $inactive = $this->registration();
        $inactive->product->update(['status' => 'inactive']);
        $this->assertTrue(Product::query()->active()->whereKey($inactive->product_id)->exists());
        $this->assertTrue(Campaign::query()->active()->whereKey($inactive->product->campaign_id)->exists());
        $expired = $this->registration();
        $expired->product->update(['end_date' => now()->subSecond()]);

        $boundary = $this->registration();
        $boundary->product->update(['end_date' => now(), 'status' => 'inactive']);
        Sanctum::actingAs(User::factory()->create(['role' => 'staff']));

        $products = $this->getJson('/api/v1/products')->assertOk();
        $this->assertEqualsCanonicalizing([$inactive->product->public_id, $boundary->product->public_id], array_column($products->json(), 'id'));
        foreach ($products->json() as $product) {
            $this->assertEqualsCanonicalizing([
                'id', 'campaign_id', 'product_id', 'name', 'description', 'price', 'mode', 'place', 'status', 'start_date', 'end_date', 'url',
            ], array_keys($product));
            $this->assertTrue(Str::isUlid($product['id']));
            $this->assertTrue(Str::isUlid($product['campaign_id']));
        }
        $this->getJson('/api/v1/products?campaign_id='.strtoupper($inactive->product->campaign->public_id).'&mode=presencial')
            ->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.id', $inactive->product->public_id)
            ->assertJsonPath('0.product_id', $inactive->product->product_id)
            ->assertJsonPath('0.campaign_id', $inactive->product->campaign->public_id)
            ->assertJsonPath('0.status', 'inactive');
        $this->getJson('/api/v1/products?campaign_id='.$inactive->product->campaign_id)
            ->assertUnprocessable()->assertJsonValidationErrors('campaign_id');
        $this->getJson('/api/v1/products?campaign_id='.Str::ulid())
            ->assertUnprocessable()->assertJsonValidationErrors('campaign_id');

        $campaigns = $this->getJson('/api/v1/campaigns')->assertOk();
        $this->assertEqualsCanonicalizing([$inactive->product->campaign->public_id, $boundary->product->campaign->public_id], array_column($campaigns->json('data'), 'id'));
        foreach ($campaigns->json('data') as $campaign) {
            $this->assertEqualsCanonicalizing(['id', 'name', 'image', 'url'], array_keys($campaign));
            $this->assertTrue(Str::isUlid($campaign['id']));
        }
    }

    public function test_campaign_verification_is_scoped_and_other_campaigns_can_be_verified_independently(): void
    {
        $first = $this->registration();
        $second = $this->registration();
        $second->update(['checkout_id' => $first->checkout_id]);

        $sameCampaign = $first->replicate(['unique_id']);
        $sameCampaign->save();

        $first->product->update(['status' => 'inactive']);
        Sanctum::actingAs(User::factory()->create(['role' => 'staff']));
        $url = '/api/v1/verify/'.$first->checkout->token;
        $payload = ['campaign_id' => $first->product->campaign->public_id];

        $this->postJson($url, $payload)->assertOk()->assertContent('"OK"');
        $this->assertSame('verified', $first->fresh()->status);
        $this->assertSame('verified', $sameCampaign->fresh()->status);
        $this->assertSame('paid', $second->fresh()->status);
        $this->assertSame('paid', $first->checkout->fresh()->status);
        $this->postJson($url, $payload)->assertUnprocessable()->assertJsonValidationErrors('unique_id');
        $this->postJson($url, $payload + ['allow-duplicates' => false])->assertUnprocessable();
        $this->postJson($url, $payload + ['allow-duplicates' => true])->assertOk();

        $this->postJson('/api/v1/verify/'.$second->unique_id, ['campaign_id' => $second->product->campaign->public_id])->assertOk();
        $this->assertSame('verified', $second->fresh()->status);
        $this->assertSame('verified', $first->checkout->fresh()->status);
    }

    public function test_campaign_verification_does_not_skip_paid_registrations_when_another_is_already_verified(): void
    {
        $first = $this->registration();
        $second = $first->replicate(['unique_id']);
        $second->save();

        $first->update(['status' => 'verified']);
        $first->checkout->update(['status' => 'verified']);
        Sanctum::actingAs(User::factory()->create(['role' => 'staff']));

        $this->postJson('/api/v1/verify/'.$first->checkout->token, ['campaign_id' => $first->product->campaign->public_id])->assertOk();
        $this->assertSame('verified', $second->fresh()->status);
    }

    public function test_campaign_without_completed_registrations_returns_a_useful_validation_error(): void
    {
        $registration = $this->registration();
        $registration->update(['status' => 'new']);
        Sanctum::actingAs(User::factory()->create(['role' => 'staff']));
        $this->post('/api/v1/verify/'.$registration->unique_id, ['campaign_id' => $registration->product->campaign->public_id])
            ->assertUnprocessable()->assertJsonValidationErrors('unique_id')
            ->assertJsonPath('message', 'No hay inscripciones completadas para esta campaña.');
        $this->assertSame('new', $registration->fresh()->status);
    }

    public function test_campaign_verification_rolls_back_all_changes_on_persistence_failure(): void
    {
        $first = $this->registration();
        $second = $first->replicate(['unique_id']);
        $second->save();
        Registration::saving(function (Registration $registration) use ($second): void {
            throw_if($registration->id === $second->id, RuntimeException::class, 'Private persistence error');
        });
        Sanctum::actingAs(User::factory()->create(['role' => 'staff']));
        $this->postJson('/api/v1/verify/'.$first->checkout->token, ['campaign_id' => $first->product->campaign->public_id])
            ->assertInternalServerError()->assertExactJson(['message' => 'No se ha podido completar la operación.']);
        $this->assertSame('paid', $first->fresh()->status);
        $this->assertSame('paid', $second->fresh()->status);
        $this->assertSame('paid', $first->checkout->fresh()->status);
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
        $payload = ['product_id' => $registration->product->public_id];

        $this->postJson($url, $payload)->assertUnauthorized()->assertExactJson(['message' => 'No autenticado o sin permisos para esta operación.']);
        foreach (['financial', 'customer'] as $role) {
            Sanctum::actingAs(User::factory()->create(['role' => $role]));
            $this->postJson($url, $payload)->assertUnauthorized()->assertExactJson(['message' => 'No autenticado o sin permisos para esta operación.']);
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
        $this->postJson('/api/v1/verify/'.$registration->unique_id, ['product_id' => $registration->product_id])
            ->assertUnprocessable()->assertJsonValidationErrors('product_id');
        $this->postJson('/api/v1/verify/'.$registration->unique_id, ['campaign_id' => (string) $registration->product->campaign_id])
            ->assertUnprocessable()->assertJsonValidationErrors('campaign_id');
        $this->postJson('/api/v1/verify/'.$registration->unique_id, ['product_id' => (string) Str::ulid()])
            ->assertUnprocessable()->assertJsonValidationErrors('product_id');
        $this->postJson('/api/v1/verify/unknown', ['product_id' => $registration->product->public_id])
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
            'product_id' => $registration->product->public_id,
        ])->assertInternalServerError()->assertExactJson(['message' => 'No se ha podido completar la operación.']);

        $this->assertDatabaseHas('registrations', ['id' => $registration->id, 'status' => 'paid']);
    }

    public function test_internal_verification_errors_return_a_safe_message_even_with_debug_enabled(): void
    {
        $registration = $this->registration();
        Sanctum::actingAs(User::factory()->create(['role' => 'staff']));
        config(['app.debug' => true]);
        Registration::saving(function (): void {
            throw new RuntimeException('Private registration details');
        });

        $this->postJson('/api/v1/verify/'.$registration->unique_id, [
            'product_id' => $registration->product->public_id,
        ])->assertInternalServerError()->assertExactJson(['message' => 'No se ha podido completar la operación.']);

        $this->assertSame('paid', $registration->fresh()->status);
    }

    public function test_login_rate_limit_preserves_status_and_retry_headers(): void
    {
        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this->postJson('/api/v1/login', [])->assertUnprocessable()->assertJsonStructure(['message', 'errors']);
        }

        $this->postJson('/api/v1/login', [])->assertTooManyRequests()->assertHeader('Retry-After')->assertContent('"KO"');
    }

    public function test_verification_allows_six_hundred_requests_per_token_without_sharing_the_ip_or_general_quota(): void
    {
        $this->freezeTime();
        $user = User::factory()->create(['role' => 'staff']);
        $first = $user->createToken('device-one')->plainTextToken;
        $second = $user->createToken('device-two')->plainTextToken;

        $this->withToken($first);
        for ($attempt = 0; $attempt < 600; $attempt++) {
            $this->postJson('/api/v1/verify/unknown', [])->assertUnprocessable()->assertJsonStructure(['message', 'errors']);
        }
        $this->postJson('/api/v1/verify/unknown', [])->assertTooManyRequests()->assertHeader('Retry-After')->assertContent('"KO"');
        $this->getJson('/api/v1/products')->assertOk();

        auth()->forgetGuards();
        $this->withToken($second)->postJson('/api/v1/verify/unknown', [])->assertUnprocessable();

        auth()->forgetGuards();
        $this->withToken($first)->postJson('/api/v1/verify/unknown', [])->assertTooManyRequests();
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
            'public_id' => strtolower((string) Str::ulid()),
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
        $product = Product::query()->create([
            'campaign_id' => $campaignId,
            'product_id' => (string) Str::uuid(),
            'name' => 'Privacy test product',
            'price' => 0,
            'start_date' => now()->subDay(),
            'end_date' => now()->addDay(),
            'max_quantity' => 0,
        ]);
        $user ??= User::factory()->create(['role' => 'customer', 'last_name' => 'Private']);
        $checkout = Checkout::query()->create([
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
