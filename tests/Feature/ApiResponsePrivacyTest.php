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
use RuntimeException;
use Tests\TestCase;

abstract class ApiResponsePrivacyTest extends TestCase
{
    protected function registration(?User $user = null): Registration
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

pest()->extend(ApiResponsePrivacyTest::class);

beforeEach(function (): void {

    $this->withHeaders([
        'User-Agent' => 'Trackit test browser',
        'Referer' => 'https://trackit.expomark.es/login',
    ]);
});

test('login returns only status and a usable token and revokes old tokens', function (): void {
    $user = User::factory()->create(['role' => 'staff', 'last_name' => 'Private']);
    $oldToken = $user->createToken('old');
    $this->registration($user);

    $response = $this->postJson('/api/v1/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertOk()->assertHeader('Content-Type', 'application/json');
    $token = $response->json('access_token');

    expect($token)->toBeString()->not->toBeEmpty();
    $response->assertExactJson(['status' => 'OK', 'access_token' => $token]);
    expect($user->tokens()->whereKey($oldToken->accessToken->id)->exists())->toBeFalse()
        ->and($user->tokens()->count())->toBe(1);
    $this->withToken($token)->getJson('/api/v1/products')->assertOk();
});

test('logout revokes only the current token', function (): void {
    $user = User::factory()->create(['role' => 'staff']);
    $currentToken = $user->createToken('current');
    $otherToken = $user->createToken('other');

    $this->withToken($currentToken->plainTextToken)->postJson('/api/v1/logout')
        ->assertOk()->assertExactJson(['message' => 'User logged out successfully']);

    expect($user->tokens()->whereKey($currentToken->accessToken->id)->exists())->toBeFalse()
        ->and($user->tokens()->whereKey($otherToken->accessToken->id)->exists())->toBeTrue();

    auth()->forgetGuards();
    $this->withToken($currentToken->plainTextToken)->getJson('/api/v1/products')->assertUnauthorized();

    auth()->forgetGuards();
    $this->withToken($otherToken->plainTextToken)->getJson('/api/v1/products')->assertOk();
});

test('public identifiers cannot be used as qr credentials', function (): void {
    Sanctum::actingAs(User::factory()->create(['role' => 'staff']));
    $registration = $this->registration();
    $payload = ['product_id' => $registration->product->public_id];

    foreach ([$registration->public_id, $registration->checkout->public_id, $registration->user->public_id] as $publicId) {
        $this->postJson('/api/v1/verify/'.$publicId, $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('unique_id');
    }
    expect($registration->fresh()->status)->toBe('paid');
    $this->postJson('/api/v1/verify/'.$registration->unique_id, $payload)->assertOk()->assertContent('"OK"');
});

test('logout requires authentication', function (): void {
    $this->postJson('/api/v1/logout')->assertUnauthorized();
});

test('session authenticated api logout does not revoke personal access tokens', function (): void {
    $user = User::factory()->create(['role' => 'admin']);
    $token = $user->createToken('other');

    $this->actingAs($user, 'web')->postJson('/api/v1/logout')
        ->assertOk()->assertExactJson(['message' => 'User logged out successfully']);

    expect($user->tokens()->whereKey($token->accessToken->id)->exists())->toBeTrue();
});

test('login validation and invalid credentials return laravel errors', function (): void {
    $user = User::factory()->create(['role' => 'staff']);

    foreach ([
        [],
        ['email' => $user->email, 'password' => 'incorrect'],
        ['email' => 'missing@example.test', 'password' => 'password'],
    ] as $payload) {
        $this->postJson('/api/v1/login', $payload)
            ->assertUnprocessable()->assertHeader('Content-Type', 'application/json')->assertJsonStructure(['message', 'errors']);
    }

    expect($user->tokens()->count())->toBe(0);
});

test('login credentials errors do not disclose whether an account exists', function (): void {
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

    expect($staff->tokens()->whereKey($existingToken->accessToken->id)->exists())->toBeTrue()
        ->and($staff->tokens()->count())->toBe(1)
        ->and($customer->tokens()->count())->toBe(0);
});

test('login validation identifies missing fields without json accept', function (): void {
    $this->post('/api/v1/login', [])->assertUnprocessable()
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonValidationErrors(['email', 'password'])
        ->assertJsonStructure(['message', 'errors']);
});

test('internal login errors return a safe message even with debug enabled', function (): void {
    $user = User::factory()->create(['role' => 'staff']);
    config(['app.debug' => true]);
    Hash::shouldReceive('check')->once()->andThrow(new RuntimeException('Private authentication details'));

    $this->postJson('/api/v1/login', [
        'email' => $user->email,
        'password' => 'password',
    ])->assertInternalServerError()->assertExactJson(['message' => 'No se ha podido completar la operación.']);
});

test('verification preserves state changes and duplicate guards without returning user data', function (string $role, bool $byCheckout, bool $byCampaign): void {
    $registration = $this->registration();
    Sanctum::actingAs(User::factory()->create(['role' => $role]));
    $uniqueId = $byCheckout ? $registration->checkout->token : $registration->unique_id;
    $payload = $byCampaign
        ? ['campaign_id' => $registration->product->campaign->public_id]
        : ['product_id' => $registration->product->public_id];
    $url = '/api/v1/verify/'.$uniqueId;

    $this->postJson($url, $payload)
        ->assertOk()->assertHeader('Content-Type', 'application/json')->assertContent('"OK"');
    expect($registration->fresh()->status)->toBe('verified')
        ->and($registration->checkout->fresh()->status)->toBe('verified');

    $this->postJson($url, $payload)->assertUnprocessable()
        ->assertJsonValidationErrors(['unique_id'])
        ->assertJsonPath('errors.unique_id.0', 'Acceso realizado anteriormente');
    $this->postJson($url, $payload + ['allow-duplicates' => true])->assertOk()->assertContent('"OK"');
})->with('verificationTargets');

test('catalogues expose only public ids and include inactive unfinished products', function (): void {
    $this->freezeTime();
    $inactive = $this->registration();
    $inactive->product->update(['status' => 'inactive']);
    expect(Product::query()->active()->whereKey($inactive->product_id)->exists())->toBeTrue()
        ->and(Campaign::query()->active()->whereKey($inactive->product->campaign_id)->exists())->toBeTrue();
    $expired = $this->registration();
    $expired->product->update(['end_date' => now()->subSecond()]);

    $boundary = $this->registration();
    $boundary->product->update(['end_date' => now(), 'status' => 'inactive']);
    Sanctum::actingAs(User::factory()->create(['role' => 'staff']));

    $products = $this->getJson('/api/v1/products')->assertOk();
    expect(array_column($products->json(), 'id'))->toEqualCanonicalizing([$inactive->product->public_id, $boundary->product->public_id]);
    foreach ($products->json() as $product) {
        expect(array_keys($product))->toEqualCanonicalizing([
            'id', 'campaign_id', 'product_id', 'name', 'description', 'price', 'mode', 'place', 'status', 'start_date', 'end_date', 'url',
        ])
            ->and(Str::isUlid($product['id']))->toBeTrue()
            ->and(Str::isUlid($product['campaign_id']))->toBeTrue();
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
    expect(array_column($campaigns->json('data'), 'id'))->toEqualCanonicalizing([$inactive->product->campaign->public_id, $boundary->product->campaign->public_id]);
    foreach ($campaigns->json('data') as $campaign) {
        expect(array_keys($campaign))->toEqualCanonicalizing(['id', 'name', 'image', 'url'])
            ->and(Str::isUlid($campaign['id']))->toBeTrue();
    }
});

test('campaign verification is scoped and other campaigns can be verified independently', function (): void {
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
    expect($first->fresh()->status)->toBe('verified')
        ->and($sameCampaign->fresh()->status)->toBe('verified')
        ->and($second->fresh()->status)->toBe('paid')
        ->and($first->checkout->fresh()->status)->toBe('paid');
    $this->postJson($url, $payload)->assertUnprocessable()->assertJsonValidationErrors('unique_id');
    $this->postJson($url, $payload + ['allow-duplicates' => false])->assertUnprocessable();
    $this->postJson($url, $payload + ['allow-duplicates' => true])->assertOk();

    $this->postJson('/api/v1/verify/'.$second->unique_id, ['campaign_id' => $second->product->campaign->public_id])->assertOk();
    expect($second->fresh()->status)->toBe('verified')
        ->and($first->checkout->fresh()->status)->toBe('verified');
});

test('campaign verification does not skip paid registrations when another is already verified', function (): void {
    $first = $this->registration();
    $second = $first->replicate(['unique_id']);
    $second->save();

    $first->update(['status' => 'verified']);
    $first->checkout->update(['status' => 'verified']);
    Sanctum::actingAs(User::factory()->create(['role' => 'staff']));

    $this->postJson('/api/v1/verify/'.$first->checkout->token, ['campaign_id' => $first->product->campaign->public_id])->assertOk();
    expect($second->fresh()->status)->toBe('verified');
});

test('campaign without completed registrations returns a useful validation error', function (): void {
    $registration = $this->registration();
    $registration->update(['status' => 'new']);
    Sanctum::actingAs(User::factory()->create(['role' => 'staff']));
    $this->post('/api/v1/verify/'.$registration->unique_id, ['campaign_id' => $registration->product->campaign->public_id])
        ->assertUnprocessable()->assertJsonValidationErrors('unique_id')
        ->assertJsonPath('message', 'No hay inscripciones completadas para esta campaña.');
    expect($registration->fresh()->status)->toBe('new');
});

test('campaign verification rolls back all changes on persistence failure', function (): void {
    $first = $this->registration();
    $second = $first->replicate(['unique_id']);
    $second->save();
    Registration::saving(function (Registration $registration) use ($second): void {
        throw_if($registration->id === $second->id, RuntimeException::class, 'Private persistence error');
    });
    Sanctum::actingAs(User::factory()->create(['role' => 'staff']));
    $this->postJson('/api/v1/verify/'.$first->checkout->token, ['campaign_id' => $first->product->campaign->public_id])
        ->assertInternalServerError()->assertExactJson(['message' => 'No se ha podido completar la operación.']);
    expect($first->fresh()->status)->toBe('paid')
        ->and($second->fresh()->status)->toBe('paid')
        ->and($first->checkout->fresh()->status)->toBe('paid');
});

dataset('verificationTargets', function (): array {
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
});

test('verification requires authentication and an allowed role', function (): void {
    $registration = $this->registration();
    $url = '/api/v1/verify/'.$registration->unique_id;
    $payload = ['product_id' => $registration->product->public_id];

    $this->postJson($url, $payload)->assertUnauthorized()->assertExactJson(['message' => 'No autenticado o sin permisos para esta operación.']);
    foreach (['financial', 'customer'] as $role) {
        Sanctum::actingAs(User::factory()->create(['role' => $role]));
        $this->postJson($url, $payload)->assertUnauthorized()->assertExactJson(['message' => 'No autenticado o sin permisos para esta operación.']);
    }

    expect($registration->fresh()->status)->toBe('paid')
        ->and($registration->checkout->fresh()->status)->toBe('paid');
});

test('invalid verification requests return laravel errors', function (): void {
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

    expect($registration->fresh()->status)->toBe('paid');
});

test('verification lookup failure is not exposed as a validation error', function (): void {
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
});

test('internal verification errors return a safe message even with debug enabled', function (): void {
    $registration = $this->registration();
    Sanctum::actingAs(User::factory()->create(['role' => 'staff']));
    config(['app.debug' => true]);
    Registration::saving(function (): void {
        throw new RuntimeException('Private registration details');
    });

    $this->postJson('/api/v1/verify/'.$registration->unique_id, [
        'product_id' => $registration->product->public_id,
    ])->assertInternalServerError()->assertExactJson(['message' => 'No se ha podido completar la operación.']);

    expect($registration->fresh()->status)->toBe('paid');
});

test('login rate limit preserves status and retry headers', function (): void {
    for ($attempt = 0; $attempt < 30; $attempt++) {
        $this->postJson('/api/v1/login', [])->assertUnprocessable()->assertJsonStructure(['message', 'errors']);
    }

    $this->postJson('/api/v1/login', [])->assertTooManyRequests()->assertHeader('Retry-After')->assertContent('"KO"');
});

test('verification allows six hundred requests per token without sharing the ip or general quota', function (): void {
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
});

test('trackit registration is removed for anonymous and authenticated requests', function (): void {
    $this->postJson('/api/v1/trackit/registration', [])->assertNotFound();
    Sanctum::actingAs(User::factory()->create(['role' => 'staff']));
    $this->postJson('/api/v1/trackit/registration', [
        'user_id' => 999,
        'products' => [999],
    ])->assertNotFound();

    $this->assertDatabaseCount('registrations', 0);
    $this->assertDatabaseCount('checkouts', 0);
});
