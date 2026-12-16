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
use Tests\TestCase;

abstract class CampaignRegistrationTokenTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    protected function campaignData(): array
    {
        return [
            'name' => 'Token campaign', 'folder' => 'tokencampaign',
            'partner_id' => Partner::query()->where('slug', 'expansion')->sole()->id,
            'mailer' => 'array', 'from_address' => 'events@example.test', 'from_name' => 'Events',
            'url' => 'https://events.example.test', 'short_name' => 'TOKEN',
            'conditions' => 'Conditions', 'legal' => 'Legal',
        ];
    }

    protected function campaign(): Campaign
    {
        return Campaign::query()->create($this->campaignData());
    }

    /** @return array<string, mixed> */
    protected function productData(Campaign $campaign): array
    {
        return [
            'campaign_id' => $campaign->id, 'product_id' => (string) Str::uuid(), 'name' => 'Token product',
            'url' => 'https://events.example.test', 'price' => 0, 'mode' => 'online',
            'start_date' => now()->subDay()->format('Y-m-d\\TH:i'),
            'end_date' => now()->addDay()->format('Y-m-d\\TH:i'), 'max_quantity' => 0,
        ];
    }

    protected function product(Campaign $campaign): Product
    {
        return Product::query()->create($this->productData($campaign));
    }

    /** @param list<string> $products
     * @return array<string, mixed>
     */
    protected function payload(array $products): array
    {
        return ['name' => 'Token', 'last_name' => 'Test', 'email' => 'token@example.test', 'products' => $products];
    }
}

pest()->extend(CampaignRegistrationTokenTest::class);

beforeEach(function (): void {

    $this->removeLegacyCheckoutProductColumn();
    Storage::fake('public');
    Event::fake([CheckoutCreated::class]);
    Notification::fake();
    Validator::fakeDnsLookups();
    $this->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test']);
    $this->withHeaders(['User-Agent' => 'Campaign integration', 'Referer' => 'https://events.example.test/form']);
});

afterEach(function (): void {
    Validator::fakeDnsLookups(false);
});

test('campaigns generate independent tokens and store only hidden hashes', function (): void {
    $campaign = $this->campaign();
    $other = $this->campaign();
    $token = $campaign->plainTextRegistrationToken;
    expect($token)->toBeString()
        ->and(strlen($token))->toBe(64)
        ->and($other->plainTextRegistrationToken)->not->toBe($token)
        ->and($campaign->fresh()->registration_token_hash)->toBe(hash('sha256', $token))
        ->and($campaign->registration_token_hash)->not->toBe($token)
        ->and($campaign->toArray())->not->toHaveKey('registration_token_hash')
        ->and($campaign->toJson())->not->toContain($token)
        ->and($campaign->fresh()->plainTextRegistrationToken)->toBeNull();

    $copy = $campaign->replicate();
    $copy->save();
    expect($copy->registration_token_hash)->not->toBe($campaign->registration_token_hash)
        ->and($campaign->fresh()->registration_token_hash)->toBe(hash('sha256', $token));
});

test('token migration preserves existing campaigns without issuing unrecoverable secrets', function (): void {
    $campaign = $this->campaign();
    $migration = require database_path('migrations/2026_12_14_140803_add_registration_token_hash_to_campaigns_table.php');
    $migration->down();

    expect(Schema::hasColumn('campaigns', 'registration_token_hash'))->toBeFalse();
    $this->assertDatabaseHas('campaigns', ['id' => $campaign->id, 'name' => $campaign->name]);
    $migration->up();
    expect(Schema::hasColumn('campaigns', 'registration_token_hash'))->toBeTrue()
        ->and($campaign->fresh()->registration_token_hash)->toBeNull();
});

test('superadmin sees the new token once after creation without plaintext in the session', function (): void {
    $this->actingAsWebUser(User::factory()->create(['role' => 'superadmin']));
    $this->post(route('campaigns.store'), $this->campaignData() + ['image' => UploadedFile::fake()->image('banner.png'), 'registration_token_hash' => 'forged'])
        ->assertSessionHasNoErrors()->assertRedirect();
    $campaign = Campaign::query()->sole();
    $encrypted = session('campaign_registration_token.'.$campaign->id);
    expect($encrypted)->toBeString();
    $token = Crypt::decryptString($encrypted);
    expect($encrypted)->not->toBe($token)
        ->and($campaign->registration_token_hash)->toBe(hash('sha256', $token));
    $this->get(route('campaigns.edit', $campaign))->assertOk()->assertSee($token)
        ->assertHeader('Cache-Control', 'no-store, private');
    $this->get(route('campaigns.edit', $campaign))->assertOk()->assertDontSee($token);
});

test('duplicating a campaign issues a new token without changing the source', function (): void {
    $campaign = $this->campaign();
    $oldHash = $campaign->registration_token_hash;
    $this->actingAsWebUser(User::factory()->create(['role' => 'superadmin']));
    $this->get(route('campaigns.create', ['duplicate' => $campaign->id]))->assertOk()
        ->assertDontSee($oldHash)->assertDontSee($campaign->plainTextRegistrationToken);
    expect(Campaign::query()->count())->toBe(1);
    $this->post(route('campaigns.store'), $this->campaignData() + ['source_campaign_id' => $campaign->id])
        ->assertSessionHasNoErrors()->assertRedirect();
    $copy = Campaign::query()->whereKeyNot($campaign->id)->sole();
    $token = Crypt::decryptString(session('campaign_registration_token.'.$copy->id));
    expect($copy->registration_token_hash)->toBe(hash('sha256', $token))->not->toBe($oldHash)
        ->and($campaign->fresh()->registration_token_hash)->toBe($oldHash)
        ->and($copy->products()->count())->toBe(0);
});

test('other backoffice roles cannot manage or receive campaign secrets', function (string $role): void {
    $this->actingAsWebUser(User::factory()->create(['role' => $role]));
    $this->post(route('campaigns.store'), $this->campaignData() + ['image' => UploadedFile::fake()->image('banner.png')])->assertSessionHasNoErrors()->assertRedirect();
    $campaign = Campaign::query()->sole();
    $hash = $campaign->registration_token_hash;
    expect($hash)->not->toBeNull()
        ->and(session('campaign_registration_token.'.$campaign->id))->toBeNull();
    $this->get(route('campaigns.edit', $campaign))->assertOk()->assertDontSee('Token de inscripción')->assertDontSee($hash);
    $this->post(route('campaigns.token', $campaign))->assertForbidden();
    expect($campaign->fresh()->registration_token_hash)->toBe($hash);
    $this->put(route('campaigns.update', $campaign), $this->campaignData() + ['registration_token_hash' => 'forged'])
        ->assertSessionHasNoErrors()->assertRedirect();
    expect($campaign->fresh()->registration_token_hash)->toBe($hash);
})->with('nonSuperadminRoles');

dataset('nonSuperadminRoles', function (): array {
    return [['admin'], ['financial']];
});

test('only superadmin can generate a token for an existing campaign and renew it', function (): void {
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
    expect($newToken)->not->toBe($token)
        ->and($campaign->fresh()->registration_token_hash)->toBe(hash('sha256', $newToken));
    $this->withToken($token)->postJson('/api/v1/registration', $this->payload([$product->public_id]))->assertUnauthorized()->assertExactJson(['message' => 'No autenticado o sin permisos para esta operación.']);
    $this->withToken($newToken)->postJson('/api/v1/registration', $this->payload([$product->public_id]))->assertOk()->assertContent('');
    $this->assertDatabaseCount('registrations', 2);
});

test('creation and duplication of products warn without changing campaign tokens', function (): void {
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
        expect($campaign->fresh()->registration_token_hash)->toBe($hash);
    }
    $this->assertDatabaseCount('products', 3);
});

test('inactive products reject the whole batch before updating the user', function (): void {
    $campaign = $this->campaign();
    $active = $this->product($campaign);
    $inactive = $this->product($campaign);
    $inactive->update(['status' => 'inactive']);

    $user = User::factory()->create(['email' => 'token@example.test', 'name' => 'Original']);

    $this->withToken($campaign->plainTextRegistrationToken)
        ->postJson('/api/v1/registration', $this->payload([$active->public_id, $inactive->public_id]))
        ->assertUnprocessable()->assertJsonValidationErrors('products.1')
        ->assertJsonFragment(['products.1' => ['Las inscripciones para este producto están desactivadas.']]);

    expect($user->fresh()->name)->toBe('Original');
    $this->assertDatabaseCount('registrations', 0);
    $this->assertDatabaseCount('checkouts', 0);
});

test('product deactivation after validation is rechecked before writing', function (): void {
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
});

test('valid token accepts all products in its campaign without expiry', function (): void {
    $campaign = $this->campaign();
    $first = $this->product($campaign);
    $second = $this->product($campaign);
    $campaign->forceFill(['created_at' => now()->subYears(5)])->save();
    $this->withToken($campaign->plainTextRegistrationToken)
        ->postJson('/api/v1/registration', $this->payload([$first->public_id, $second->public_id]))->assertOk()->assertContent('');
    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('checkouts', 1);
    $this->assertDatabaseCount('registrations', 2);
});

test('missing invalid or internal tokens do not authenticate and do not leak secrets', function (): void {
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
});

test('out of scope and mixed batches are rejected before updating the user', function (): void {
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
        expect($user->fresh()->getAttributes())->toBe($attributes);
    }
    $this->assertDatabaseCount('checkouts', 0);
    $this->assertDatabaseCount('registrations', 0);
});

test('a token from another tenant does not authorize even when campaign ids match', function (): void {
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
        expect(DB::connection('other_tenant')->table('campaigns')->value('registration_token_hash'))->toBe(hash('sha256', $foreignToken));
    } finally {
        DB::purge('other_tenant');
    }
});

test('campaign tokens do not grant access to other api endpoints', function (): void {
    $campaign = $this->campaign();
    $this->withToken($campaign->plainTextRegistrationToken);
    $this->getJson('/api/v1/products')->assertUnauthorized();
    $this->getJson('/api/v1/campaigns')->assertUnauthorized();
    $this->postJson('/api/v1/verify/not-a-registration')->assertUnauthorized()->assertExactJson(['message' => 'No autenticado o sin permisos para esta operación.']);
});

test('guests and non backoffice users cannot rotate tokens', function (): void {
    $campaign = $this->campaign();
    $hash = $campaign->registration_token_hash;
    $this->post(route('campaigns.token', $campaign))->assertRedirect(route('login'));
    foreach (['customer', 'staff'] as $role) {
        $this->actingAsWebUser(User::factory()->create(['role' => $role]))
            ->post(route('campaigns.token', $campaign))->assertRedirect(route('login'));
    }
    expect($campaign->fresh()->registration_token_hash)->toBe($hash);
});

test('rotation after validation is rechecked before writing', function (): void {
    $campaign = $this->campaign();
    $product = $this->product($campaign);
    $token = $campaign->plainTextRegistrationToken;
    $this->app->afterResolving(RegistrationRequest::class, function (RegistrationRequest $request) use ($campaign): void {
        expect($request->validated())->not->toBeEmpty();
        $campaign->generateRegistrationToken();
        $campaign->save();
    });
    $this->withToken($token)->postJson('/api/v1/registration', $this->payload([$product->public_id]))
        ->assertUnauthorized()->assertExactJson(['message' => 'No autenticado o sin permisos para esta operación.']);
    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('checkouts', 0);
    $this->assertDatabaseCount('registrations', 0);
});

test('product reassignment after validation is rechecked before writing', function (): void {
    $campaign = $this->campaign();
    $other = $this->campaign();
    $product = $this->product($campaign);
    $this->app->afterResolving(RegistrationRequest::class, function (RegistrationRequest $request) use ($product, $other): void {
        expect($request->validated())->not->toBeEmpty();
        $product->update(['campaign_id' => $other->id]);
    });
    $this->withToken($campaign->plainTextRegistrationToken)->postJson('/api/v1/registration', $this->payload([$product->public_id]))
        ->assertForbidden()->assertExactJson(['message' => 'No tienes permiso para realizar esta operación.']);
    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('checkouts', 0);
    $this->assertDatabaseCount('registrations', 0);
});
