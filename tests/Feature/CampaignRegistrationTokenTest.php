<?php

namespace Tests\Feature;

use App\Events\CheckoutCreated;
use App\Http\Requests\Api\RegistrationRequest;
use App\Models\Campaign;
use App\Models\Partner;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CampaignRegistrationTokenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->removeLegacyCheckoutProductColumn();
        Storage::fake('public');
        Event::fake([CheckoutCreated::class]);
        Notification::fake();
        Validator::fakeDnsLookups();
        $this->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test']);
        $this->withHeaders(['User-Agent' => 'Campaign integration', 'Referer' => 'https://events.example.test/form']);
    }

    protected function tearDown(): void
    {
        Validator::fakeDnsLookups(false);
        parent::tearDown();
    }

    public function test_campaigns_generate_independent_tokens_and_store_only_hidden_hashes(): void
    {
        $campaign = $this->campaign();
        $other = $this->campaign();
        $token = $campaign->plainTextRegistrationToken;
        $this->assertIsString($token);
        $this->assertSame(64, strlen($token));
        $this->assertNotSame($token, $other->plainTextRegistrationToken);
        $this->assertSame(hash('sha256', $token), $campaign->fresh()->registration_token_hash);
        $this->assertNotSame($token, $campaign->registration_token_hash);
        $this->assertArrayNotHasKey('registration_token_hash', $campaign->toArray());
        $this->assertStringNotContainsString($token, $campaign->toJson());
        $this->assertNull($campaign->fresh()->plainTextRegistrationToken);

        $copy = $campaign->replicate();
        $copy->save();
        $this->assertNotSame($campaign->registration_token_hash, $copy->registration_token_hash);
        $this->assertSame(hash('sha256', $token), $campaign->fresh()->registration_token_hash);
    }

    public function test_token_migration_preserves_existing_campaigns_without_issuing_unrecoverable_secrets(): void
    {
        $campaign = $this->campaign();
        $migration = require database_path('migrations/2026_12_14_140803_add_registration_token_hash_to_campaigns_table.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('campaigns', 'registration_token_hash'));
        $this->assertDatabaseHas('campaigns', ['id' => $campaign->id, 'name' => $campaign->name]);
        $migration->up();
        $this->assertTrue(Schema::hasColumn('campaigns', 'registration_token_hash'));
        $this->assertNull($campaign->fresh()->registration_token_hash);
    }

    public function test_superadmin_sees_the_new_token_once_after_creation_without_plaintext_in_the_session(): void
    {
        $this->actingAsWebUser(User::factory()->create(['role' => 'superadmin']));
        $this->post(route('campaigns.store'), $this->campaignData() + ['image' => UploadedFile::fake()->image('banner.png'), 'registration_token_hash' => 'forged'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $campaign = Campaign::query()->sole();
        $encrypted = session('campaign_registration_token.'.$campaign->id);
        $this->assertIsString($encrypted);
        $token = Crypt::decryptString($encrypted);
        $this->assertNotSame($token, $encrypted);
        $this->assertSame(hash('sha256', $token), $campaign->registration_token_hash);
        $this->get(route('campaigns.edit', $campaign))->assertOk()->assertSee($token)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->get(route('campaigns.edit', $campaign))->assertOk()->assertDontSee($token);
    }

    public function test_duplicating_a_campaign_issues_a_new_token_without_changing_the_source(): void
    {
        $campaign = $this->campaign();
        $oldHash = $campaign->registration_token_hash;
        $this->actingAsWebUser(User::factory()->create(['role' => 'superadmin']));
        $this->get(route('campaigns.create', ['duplicate' => $campaign->id]))->assertOk()
            ->assertDontSee($oldHash)->assertDontSee($campaign->plainTextRegistrationToken);
        $this->assertSame(1, Campaign::query()->count());
        $this->post(route('campaigns.store'), $this->campaignData() + ['source_campaign_id' => $campaign->id])
            ->assertSessionHasNoErrors()->assertRedirect();
        $copy = Campaign::query()->whereKeyNot($campaign->id)->sole();
        $token = Crypt::decryptString(session('campaign_registration_token.'.$copy->id));
        $this->assertSame(hash('sha256', $token), $copy->registration_token_hash);
        $this->assertNotSame($oldHash, $copy->registration_token_hash);
        $this->assertSame($oldHash, $campaign->fresh()->registration_token_hash);
        $this->assertSame(0, $copy->products()->count());
    }

    #[DataProvider('nonSuperadminRoles')]
    public function test_other_backoffice_roles_cannot_manage_or_receive_campaign_secrets(string $role): void
    {
        $this->actingAsWebUser(User::factory()->create(['role' => $role]));
        $this->post(route('campaigns.store'), $this->campaignData() + ['image' => UploadedFile::fake()->image('banner.png')])->assertSessionHasNoErrors()->assertRedirect();
        $campaign = Campaign::query()->sole();
        $hash = $campaign->registration_token_hash;
        $this->assertNotNull($hash);
        $this->assertNull(session('campaign_registration_token.'.$campaign->id));
        $this->get(route('campaigns.edit', $campaign))->assertOk()->assertDontSee('Token de inscripción')->assertDontSee($hash);
        $this->post(route('campaigns.token', $campaign))->assertForbidden();
        $this->assertSame($hash, $campaign->fresh()->registration_token_hash);
        $this->put(route('campaigns.update', $campaign), $this->campaignData() + ['registration_token_hash' => 'forged'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame($hash, $campaign->fresh()->registration_token_hash);
    }

    public static function nonSuperadminRoles(): array
    {
        return [['admin'], ['financial']];
    }

    public function test_only_superadmin_can_generate_a_token_for_an_existing_campaign_and_renew_it(): void
    {
        $campaign = $this->campaign();
        $campaign->forceFill(['registration_token_hash' => null])->save();
        $product = $this->product($campaign);
        $this->postJson('/api/v1/registration', $this->payload([$product->public_id]))->assertUnauthorized()->assertExactJson(['message' => 'No autenticado o sin permisos para esta operación.']);
        $this->actingAsWebUser(User::factory()->create(['role' => 'superadmin']));
        $this->get(route('campaigns.edit', $campaign))->assertOk()->assertSee('Generar token');
        $this->post(route('campaigns.token', $campaign))->assertRedirect(route('campaigns.edit', $campaign));
        $token = Crypt::decryptString(session('campaign_registration_token.'.$campaign->id));
        $this->withToken($token)->postJson('/api/v1/registration', $this->payload([$product->public_id]))->assertOk()->assertContent('');

        $this->post(route('campaigns.token', $campaign))->assertRedirect();
        $newToken = Crypt::decryptString(session('campaign_registration_token.'.$campaign->id));
        $this->assertNotSame($token, $newToken);
        $this->assertSame(hash('sha256', $newToken), $campaign->fresh()->registration_token_hash);
        $this->withToken($token)->postJson('/api/v1/registration', $this->payload([$product->public_id]))->assertUnauthorized()->assertExactJson(['message' => 'No autenticado o sin permisos para esta operación.']);
        $this->withToken($newToken)->postJson('/api/v1/registration', $this->payload([$product->public_id]))->assertOk()->assertContent('');
        $this->assertDatabaseCount('registrations', 2);
    }

    public function test_creation_and_duplication_of_products_warn_without_changing_campaign_tokens(): void
    {
        $campaign = $this->campaign();
        $source = $this->product($campaign);
        $hash = $campaign->registration_token_hash;
        $this->actingAsWebUser(User::factory()->create(['role' => 'admin']));
        foreach ([[], ['duplicate' => $source->id]] as $query) {
            $this->get(route('products.create', $query))->assertOk()
                ->assertSee('Este producto utiliza el token de su campaña')
                ->assertDontSee($campaign->plainTextRegistrationToken)->assertDontSee($hash);
            $this->post(route('products.store'), $this->productData($campaign))
                ->assertSessionHasNoErrors()->assertRedirect();
            $product = Product::query()->latest('id')->firstOrFail();
            $this->get(route('products.show', $product))->assertOk()
                ->assertSee('Este producto utiliza el token de su campaña')->assertSee('todos los productos');
            $this->assertSame($hash, $campaign->fresh()->registration_token_hash);
        }
        $this->assertDatabaseCount('products', 3);
    }

    public function test_inactive_products_reject_the_whole_batch_before_updating_the_user(): void
    {
        $campaign = $this->campaign();
        $active = $this->product($campaign);
        $inactive = $this->product($campaign);
        $inactive->update(['status' => 'inactive']);

        $user = User::factory()->create(['email' => 'token@example.test', 'name' => 'Original']);

        $this->withToken($campaign->plainTextRegistrationToken)
            ->postJson('/api/v1/registration', $this->payload([$active->public_id, $inactive->public_id]))
            ->assertUnprocessable()->assertJsonValidationErrors('products.1')
            ->assertJsonFragment(['products.1' => ['Las inscripciones para este producto están desactivadas.']]);

        $this->assertSame('Original', $user->fresh()->name);
        $this->assertDatabaseCount('registrations', 0);
        $this->assertDatabaseCount('checkouts', 0);
    }

    public function test_product_deactivation_after_validation_is_rechecked_before_writing(): void
    {
        $campaign = $this->campaign();
        $product = $this->product($campaign);
        $this->app->afterResolving(RegistrationRequest::class, function () use ($product): void {
            $product->update(['status' => 'inactive']);
        });

        $this->withToken($campaign->plainTextRegistrationToken)
            ->postJson('/api/v1/registration', $this->payload([$product->public_id]))
            ->assertUnprocessable()->assertJsonValidationErrors('products.0');
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('checkouts', 0);
    }

    public function test_valid_token_accepts_all_products_in_its_campaign_without_expiry(): void
    {
        $campaign = $this->campaign();
        $first = $this->product($campaign);
        $second = $this->product($campaign);
        $campaign->forceFill(['created_at' => now()->subYears(5)])->save();
        $this->withToken($campaign->plainTextRegistrationToken)
            ->postJson('/api/v1/registration', $this->payload([$first->public_id, $second->public_id]))->assertOk()->assertContent('');
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('checkouts', 1);
        $this->assertDatabaseCount('registrations', 2);
    }

    public function test_missing_invalid_or_internal_tokens_do_not_authenticate_and_do_not_leak_secrets(): void
    {
        $campaign = $this->campaign();
        $product = $this->product($campaign);
        $this->postJson('/api/v1/registration', [])->assertUnauthorized()->assertExactJson(['message' => 'No autenticado o sin permisos para esta operación.']);
        $staff = User::factory()->create(['role' => 'superadmin']);
        Sanctum::actingAs($staff);
        $this->postJson('/api/v1/registration', $this->payload([$product->public_id]))->assertUnauthorized()->assertExactJson(['message' => 'No autenticado o sin permisos para esta operación.']);
        foreach (['invalid-token', $campaign->registration_token_hash, $staff->createToken('internal')->plainTextToken] as $token) {
            $this->withToken($token)->postJson('/api/v1/registration', $this->payload([$product->public_id]))
                ->assertUnauthorized()->assertExactJson(['message' => 'No autenticado o sin permisos para esta operación.']);
        }
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('checkouts', 0);
        $this->assertDatabaseCount('registrations', 0);
    }

    public function test_out_of_scope_and_mixed_batches_are_rejected_before_updating_the_user(): void
    {
        $campaign = $this->campaign();
        $local = $this->product($campaign);
        $foreign = $this->product($this->campaign());
        $orphan = $this->product($campaign);
        $orphan->update(['campaign_id' => null]);

        $user = User::factory()->create(['email' => 'token@example.test', 'name' => 'Original', 'role' => 'customer']);
        $attributes = $user->fresh()->getAttributes();
        foreach ([[$foreign->public_id], [$local->public_id, $foreign->public_id], [$local->public_id, $orphan->public_id]] as $ids) {
            $this->withToken($campaign->plainTextRegistrationToken)
                ->postJson('/api/v1/registration', $this->payload($ids))->assertForbidden()->assertExactJson(['message' => 'No tienes permiso para realizar esta operación.']);
            $this->assertSame($attributes, $user->fresh()->getAttributes());
        }
        $this->assertDatabaseCount('checkouts', 0);
        $this->assertDatabaseCount('registrations', 0);
    }

    public function test_a_token_from_another_tenant_does_not_authorize_even_when_campaign_ids_match(): void
    {
        $campaign = $this->campaign();
        $product = $this->product($campaign);
        $foreignToken = Str::random(64);
        config(['database.connections.other_tenant' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);

        try {
            Schema::connection('other_tenant')->create('campaigns', function (Blueprint $table): void {
                $table->id();
                $table->string('registration_token_hash', 64);
            });
            DB::connection('other_tenant')->table('campaigns')->insert([
                'id' => $campaign->id, 'registration_token_hash' => hash('sha256', $foreignToken),
            ]);
            $this->withToken($foreignToken)->postJson('/api/v1/registration', $this->payload([$product->public_id]))
                ->assertUnauthorized()->assertExactJson(['message' => 'No autenticado o sin permisos para esta operación.']);
            $this->assertDatabaseCount('users', 0);
            $this->assertDatabaseCount('checkouts', 0);
            $this->assertDatabaseCount('registrations', 0);
            $this->assertSame(hash('sha256', $foreignToken), DB::connection('other_tenant')->table('campaigns')->value('registration_token_hash'));
        } finally {
            DB::purge('other_tenant');
        }
    }

    public function test_campaign_tokens_do_not_grant_access_to_other_api_endpoints(): void
    {
        $campaign = $this->campaign();
        $this->withToken($campaign->plainTextRegistrationToken);
        $this->getJson('/api/v1/products')->assertUnauthorized();
        $this->getJson('/api/v1/campaigns')->assertUnauthorized();
        $this->postJson('/api/v1/verify/not-a-registration')->assertUnauthorized()->assertExactJson(['message' => 'No autenticado o sin permisos para esta operación.']);
    }

    public function test_guests_and_non_backoffice_users_cannot_rotate_tokens(): void
    {
        $campaign = $this->campaign();
        $hash = $campaign->registration_token_hash;
        $this->post(route('campaigns.token', $campaign))->assertRedirect(route('login'));
        foreach (['customer', 'staff'] as $role) {
            $this->actingAsWebUser(User::factory()->create(['role' => $role]))
                ->post(route('campaigns.token', $campaign))->assertRedirect(route('login'));
        }
        $this->assertSame($hash, $campaign->fresh()->registration_token_hash);
    }

    public function test_rotation_after_validation_is_rechecked_before_writing(): void
    {
        $campaign = $this->campaign();
        $product = $this->product($campaign);
        $token = $campaign->plainTextRegistrationToken;
        $this->app->afterResolving(RegistrationRequest::class, function (RegistrationRequest $request) use ($campaign): void {
            $this->assertNotEmpty($request->validated());
            $campaign->generateRegistrationToken();
            $campaign->save();
        });
        $this->withToken($token)->postJson('/api/v1/registration', $this->payload([$product->public_id]))
            ->assertUnauthorized()->assertExactJson(['message' => 'No autenticado o sin permisos para esta operación.']);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('checkouts', 0);
        $this->assertDatabaseCount('registrations', 0);
    }

    public function test_product_reassignment_after_validation_is_rechecked_before_writing(): void
    {
        $campaign = $this->campaign();
        $other = $this->campaign();
        $product = $this->product($campaign);
        $this->app->afterResolving(RegistrationRequest::class, function (RegistrationRequest $request) use ($product, $other): void {
            $this->assertNotEmpty($request->validated());
            $product->update(['campaign_id' => $other->id]);
        });
        $this->withToken($campaign->plainTextRegistrationToken)->postJson('/api/v1/registration', $this->payload([$product->public_id]))
            ->assertForbidden()->assertExactJson(['message' => 'No tienes permiso para realizar esta operación.']);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('checkouts', 0);
        $this->assertDatabaseCount('registrations', 0);
    }

    /** @return array<string, mixed> */
    private function campaignData(): array
    {
        return [
            'name' => 'Token campaign', 'folder' => 'tokencampaign',
            'partner_id' => Partner::query()->where('slug', 'expansion')->sole()->id,
            'mailer' => 'array', 'from_address' => 'events@example.test', 'from_name' => 'Events',
            'url' => 'https://events.example.test', 'short_name' => 'TOKEN',
            'conditions' => 'Conditions', 'legal' => 'Legal',
        ];
    }

    private function campaign(): Campaign
    {
        return Campaign::query()->create($this->campaignData());
    }

    /** @return array<string, mixed> */
    private function productData(Campaign $campaign): array
    {
        return [
            'campaign_id' => $campaign->id, 'product_id' => (string) Str::uuid(), 'name' => 'Token product',
            'url' => 'https://events.example.test', 'price' => 0, 'mode' => 'online',
            'start_date' => now()->subDay()->format('Y-m-d\\TH:i'),
            'end_date' => now()->addDay()->format('Y-m-d\\TH:i'), 'max_quantity' => 0,
        ];
    }

    private function product(Campaign $campaign): Product
    {
        return Product::query()->create($this->productData($campaign));
    }

    /** @param list<string> $products
     * @return array<string, mixed>
     */
    private function payload(array $products): array
    {
        return ['name' => 'Token', 'last_name' => 'Test', 'email' => 'token@example.test', 'products' => $products];
    }
}
