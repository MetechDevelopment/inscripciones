<?php

namespace Tests\Feature;

use App\Events\CheckoutCreated;
use App\Models\Campaign;
use App\Models\Product;
use App\Models\Registration;
use App\Models\User;
use App\Notifications\CheckoutPaid;
use App\Services\MailSafetyLimits;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Assert;
use RuntimeException;
use Spatie\Multitenancy\Actions\MakeTenantCurrentAction;
use Spatie\Multitenancy\Models\Tenant;
use Tests\TestCase;

abstract class PublicRegistrationSecurityTest extends TestCase
{
    use DatabaseTransactions;

    protected Campaign $campaign;

    protected function product(int $seconds): Product
    {
        return Product::query()->create([
            'campaign_id' => $this->campaign->id,
            'product_id' => (string) Str::uuid(),
            'url' => 'https://events.example.test',
            'name' => 'End date test product',
            'price' => 0,
            'start_date' => now()->subDay(),
            'end_date' => now()->addSeconds($seconds),
            'max_quantity' => 0,
        ]);
    }

    /**
     * @return array{
     *     products: list<string>,
     *     name: string,
     *     last_name: string,
     *     email: string,
     *     password: string,
     *     password_confirmation: string,
     *     tax_id: ?string,
     *     phone: ?string,
     *     company: ?string,
     *     position: ?string,
     *     advertising: bool
     * }
     */
    protected function registrationData(): array
    {
        Notification::fake();
        Event::fake([CheckoutCreated::class]);

        return [
            'products' => [$this->product(3600)->public_id],
            'name' => 'Test',
            'last_name' => 'Registration',
            'email' => 'registration-security@example.test',
            'password' => 'new-account-password',
            'password_confirmation' => 'new-account-password',
            'tax_id' => null,
            'phone' => null,
            'company' => null,
            'position' => null,
            'advertising' => false,
        ];
    }
}

pest()->extend(PublicRegistrationSecurityTest::class);

beforeEach(function (): void {

    $this->removeLegacyCheckoutProductColumn();

    $this->campaign = Campaign::query()->create([
        'name' => 'Registration security test event',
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
    $token = $this->campaign->plainTextRegistrationToken;
    expect($token)->not->toBeNull();
    $this->withToken($token);

    $this->withHeaders([
        'User-Agent' => 'Registration test browser',
        'Referer' => 'https://events.example.test/form',
    ]);
});

test('api registration preserves existing account credentials', function (string $role, ?string $password): void {
    $user = User::factory()->create([
        'last_name' => 'Existing',
        'role' => $role,
        'password' => $password === null ? null : Hash::make($password),
    ]);
    $originalHash = $user->password;

    $this->postJson('/api/v1/registration', array_merge($this->registrationData(), [
        'email' => $user->email,
        'password' => 'replacement-password',
        'role' => 'admin',
    ]))->assertOk()->assertContent('');

    $user->refresh();
    expect($user->password)->toBe($originalHash)
        ->and($user->role)->toBe($role)
        ->and(User::query()->where('email', $user->email)->count())->toBe(1);
})->with('existingAccounts');

test('api registration preserves the staff account', function (): void {
    $user = User::factory()->create([
        'role' => 'staff',
        'advertising' => true,
        'data' => ['department' => 'original'],
    ])->refresh();
    $original = $user->getAttributes();
    $data = array_merge($this->registrationData(), [
        'email' => $user->email,
        'tax_id' => 'abc123',
        'phone' => '123456789',
        'company' => 'Replacement company',
        'position' => 'Replacement position',
        'data' => ['department' => 'replacement'],
    ]);
    unset($data['advertising']);

    $this->postJson('/api/v1/registration', $data)->assertOk()->assertContent('');

    expect($user->fresh()->getAttributes())->toBe($original);
});

test('api registration still updates allowed fields for existing customers', function (): void {
    $user = User::factory()->create([
        'role' => 'customer',
        'phone' => '123456789',
        'advertising' => true,
        'data' => ['original'],
    ]);

    $this->postJson('/api/v1/registration', array_merge($this->registrationData(), [
        'email' => $user->email,
        'tax_id' => 'abc123',
        'phone' => '987654321',
        'data' => ['new'],
    ]))->assertOk()->assertContent('');

    $user->refresh();
    expect($user->tax_id)->toBe('ABC123')
        ->and($user->phone)->toBe('987654321')
        ->and($user->name)->toBe('Test')
        ->and($user->last_name)->toBe('Registration')
        ->and($user->advertising)->toBeFalse()
        ->and($user->data)->toBe(['original', 'new']);
});

dataset('existingAccounts', function (): array {
    return [
        'customer' => ['customer', 'original-password'],
        'administrator' => ['admin', 'original-password'],
        'superadministrator' => ['superadmin', 'original-password'],
        'financial' => ['financial', 'original-password'],
        'staff' => ['staff', 'original-password'],
        'customer without password' => ['customer', null],
    ];
});

test('api registration creates only customers', function (mixed $role): void {
    $data = $this->registrationData();
    if ($role !== null) {
        $data['role'] = $role;
    }

    $response = $this->postJson('/api/v1/registration', $data)->assertOk();

    $user = User::query()->where('email', $data['email'])->firstOrFail();
    $response->assertContent('');
    expect($user->role)->toBe('customer')
        ->and($user->password)->toBeNull();
})->with('publicRoles');

test('api registration does not require a password', function (): void {
    $data = $this->registrationData();
    unset($data['password'], $data['password_confirmation']);

    $response = $this->postJson('/api/v1/registration', $data)->assertOk();

    $user = User::query()->where('email', $data['email'])->firstOrFail();
    $response->assertContent('');
    expect($user->role)->toBe('customer')
        ->and($user->password)->toBeNull();
});

test('registration with an automatic action returns an empty 200', function (): void {
    $data = $this->registrationData();
    Product::query()->where('public_id', $data['products'][0])->firstOrFail()->update(['first_action' => 'pay']);

    $this->postJson('/api/v1/registration', $data)
        ->assertOk()->assertContent('');

    $user = User::query()->where('email', $data['email'])->firstOrFail();
    expect($user->checkouts()->sole()->status)->toBe('paid')
        ->and($user->registrations()->count())->toBe(1);
    Notification::assertSentTo($user, CheckoutPaid::class);
});

test('registration returns laravel validation errors with or without json accept', function (): void {
    config(['app.debug' => true]);

    foreach ([true, false] as $json) {
        $response = $json
            ? $this->postJson('/api/v1/registration', [])
            : $this->post('/api/v1/registration', []);

        $response->assertUnprocessable()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonStructure(['message', 'errors'])
            ->assertJsonValidationErrors(['name', 'last_name', 'email', 'products'])
            ->assertJsonPath('errors.email.0', 'El email es obligatorio para registrar al usuario.');

        expect($response->json('message'))->toBeString()
            ->and(array_keys($response->json()))->toBe(['message', 'errors']);
    }

    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('registrations', 0);
    $this->assertDatabaseCount('checkouts', 0);
});

test('registration validation does not echo submitted personal data', function (): void {
    $data = $this->registrationData();
    $data['email'] = 'private-invalid-email';
    $data['phone'] = 'private-phone';
    $data['company'] = 'Private company';

    $this->postJson('/api/v1/registration', $data)
        ->assertUnprocessable()->assertJsonValidationErrors(['email'])->assertDontSeeHtml($data['email'])->assertDontSeeHtml($data['phone'])->assertDontSeeHtml($data['company']);

    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('registrations', 0);
});

test('mail budget block preserves a valid registration', function (): void {
    $data = $this->registrationData();
    Notification::swap(new ChannelManager($this->app));
    config([
        'mail_limits.mail_per_minute' => 1,
        'queue.default' => 'database',
        'queue.connections.database.connection' => 'tenant',
    ]);
    Tenant::current()->save();
    resolve(MakeTenantCurrentAction::class)->execute(Tenant::current());
    resolve(MailSafetyLimits::class)->reserveMail();

    $this->postJson('/api/v1/registration', $data)->assertOk()->assertContent('');
    $this->assertDatabaseCount('registrations', 1);
    $this->assertDatabaseCount('checkouts', 1);
    expect(Queue::size())->toBe(1);
    $worker = resolve('queue.worker');
    $worker->runNextJob('database', 'default', new WorkerOptions);

    expect(Queue::size())->toBe(0);
    $this->assertDatabaseCount('failed_jobs', 0);
    $this->assertDatabaseCount('registration_acknowledgements', 1);
    $transport = Mail::mailer('array')->getSymfonyTransport();
    Assert::assertInstanceOf(ArrayTransport::class, $transport);
    expect($transport->messages())->toBeEmpty();
});

test('rate limited registration returns only ko and preserves retry headers', function (): void {
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.123']);

    for ($attempt = 0; $attempt < 15; $attempt++) {
        $this->postJson('/api/v1/registration', [])
            ->assertUnprocessable()->assertJsonStructure(['message', 'errors']);
    }

    $this->postJson('/api/v1/registration', [])->assertTooManyRequests()->assertHeader('Retry-After')
        ->assertHeader('Content-Type', 'application/json')->assertContent('"KO"');
});

test('standalone api registration is disabled', function (): void {
    $this->withoutToken();
    $data = $this->registrationData();

    $this->postJson('/api/v1/register', $data)->assertNotFound();

    $this->assertDatabaseMissing('users', ['email' => $data['email']]);
});

test('user and multiple products are registered together without a checkout product column', function (): void {
    $data = $this->registrationData();
    $first = Product::query()->where('public_id', $data['products'][0])->firstOrFail();
    $first->update(['price' => 20]);

    $second = $this->product(7200);
    $second->update(['price' => 30]);
    $data['products'][] = $second->public_id;
    $data['products'][] = strtoupper($first->public_id);
    $data['metadata'] = ['source' => 'api'];
    $data['type'] = 'invitado';
    $data['promo'] = 'INVITATION';

    $this->postJson('/api/v1/registration', $data)->assertOk()
        ->assertContent('');

    $user = User::query()->where('email', $data['email'])->firstOrFail();
    $checkout = $user->checkouts()->sole();
    expect(Schema::connection('tenant')->hasColumn('checkouts', 'product_id'))->toBeFalse()
        ->and($checkout->getAttributes())->not->toHaveKey('product_id')
        ->and($checkout->products()->orderBy('products.id')->pluck('products.id')->all())->toBe([$first->id, $first->id, $second->id])
        ->and($checkout->campaign->id)->toBe($first->campaign_id)
        ->and($checkout->registrations()->count())->toBe(3)
        ->and($checkout->user_id)->toBe($user->id)
        ->and($checkout->amount)->toEqual(70);
    foreach ([$first->id, $second->id] as $productId) {
        $this->assertDatabaseHas('registrations', [
            'user_id' => $user->id,
            'product_id' => $productId,
            'checkout_id' => $checkout->id,
            'type' => 'invitado',
            'promo' => 'INVITATION',
        ]);
    }
    expect($checkout->registrations()->first()->metadata)->toBe(['source' => 'api']);
    Notification::assertSentTo($user, \App\Notifications\CheckoutCreated::class);
    Event::assertDispatched(CheckoutCreated::class);
});

test('email selects the user even if another user id is supplied', function (): void {
    $data = $this->registrationData();
    $other = User::factory()->create(['role' => 'customer']);
    $data['user_id'] = $other->id;

    $response = $this->postJson('/api/v1/registration', $data)->assertOk();

    User::query()->where('email', $data['email'])->firstOrFail();
    $response->assertContent('');
    expect($other->registrations()->count())->toBe(0);
});

test('existing profile fields not sent are preserved', function (): void {
    $user = User::factory()->create([
        'role' => 'customer',
        'phone' => '123456789',
        'advertising' => true,
    ]);
    $data = $this->registrationData();
    $data['email'] = $user->email;
    unset($data['phone'], $data['advertising']);

    $this->postJson('/api/v1/registration', $data)->assertOk();

    expect($user->fresh()->phone)->toBe('123456789')
        ->and($user->fresh()->advertising)->toBeTrue();
});

test('registration requires email even when user id is supplied', function (): void {
    $user = User::factory()->create(['role' => 'customer']);
    $data = $this->registrationData();

    $this->postJson('/api/v1/registration', [
        'user_id' => $user->id,
        'products' => $data['products'],
    ])->assertUnprocessable()->assertJsonStructure(['message', 'errors']);

    expect(User::query()->count())->toBe(1)
        ->and($user->registrations()->count())->toBe(0);
});

test('invalid products do not create a user', function (mixed $products): void {
    $data = $this->registrationData();
    $data['products'] = $products;

    $this->postJson('/api/v1/registration', $data)
        ->assertUnprocessable()->assertJsonStructure(['message', 'errors']);

    $this->assertDatabaseMissing('users', ['email' => $data['email']]);
    $this->assertDatabaseCount('checkouts', 0);
    $this->assertDatabaseCount('registrations', 0);
    Notification::assertNothingSent();
})->with('invalidProducts');

dataset('invalidProducts', function (): array {
    return [
        'empty' => [[]],
        'missing' => [null],
        'not an array' => ['invalid'],
        'unknown product' => [['01j00000000000000000000000']],
        'malformed id' => [[['id' => 1]]],
    ];
});

test('legacy numeric product ids reject the entire registration', function (): void {
    $data = $this->registrationData();
    $product = Product::query()->where('public_id', $data['products'][0])->firstOrFail();

    foreach ([$product->id, (string) $product->id] as $legacyId) {
        $data['products'][1] = $legacyId;
        $this->postJson('/api/v1/registration', $data)
            ->assertUnprocessable()->assertJsonValidationErrors('products.1');
    }

    $this->assertDatabaseMissing('users', ['email' => $data['email']]);
    $this->assertDatabaseCount('checkouts', 0);
    $this->assertDatabaseCount('registrations', 0);
    Notification::assertNothingSent();
});

test('expired products reject the entire new user registration', function (): void {
    $data = $this->registrationData();
    $data['products'][] = $this->product(-60)->public_id;

    $this->postJson('/api/v1/registration', $data)
        ->assertUnprocessable()->assertJsonStructure(['message', 'errors']);

    $this->assertDatabaseMissing('users', ['email' => $data['email']]);
    $this->assertDatabaseCount('registrations', 0);
    $this->assertDatabaseCount('checkouts', 0);
});

test('product limits use the existing user found by email', function (): void {
    $data = $this->registrationData();
    $product = Product::query()->where('public_id', $data['products'][0])->firstOrFail();
    $product->update(['max_quantity' => 1]);
    $this->postJson('/api/v1/registration', $data)->assertOk();
    $data['company'] = 'Must not be saved';

    $this->postJson('/api/v1/registration', $data)
        ->assertUnprocessable()->assertJsonValidationErrors(['products'])
        ->assertJsonPath('errors.products.0', 'No se puede registrar dos veces al mismo evento.');

    $this->assertDatabaseCount('users', 1);
    $this->assertDatabaseCount('registrations', 1);
    $this->assertDatabaseCount('checkouts', 1);
    expect(User::query()->first()->company)->toBeNull();
});

test('repeated products cannot exceed the limit for a new user', function (): void {
    $data = $this->registrationData();
    Product::query()->where('public_id', $data['products'][0])->firstOrFail()->update(['max_quantity' => 1]);
    $data['products'][] = $data['products'][0];

    $this->postJson('/api/v1/registration', $data)
        ->assertUnprocessable()->assertJsonStructure(['message', 'errors']);

    $this->assertDatabaseMissing('users', ['email' => $data['email']]);
    $this->assertDatabaseCount('registrations', 0);
    $this->assertDatabaseCount('checkouts', 0);
});

test('persistence failure rolls back the user checkout and all registrations', function (): void {
    $data = $this->registrationData();
    $data['products'][] = $this->product(7200)->public_id;
    $created = 0;
    Registration::creating(function () use (&$created): void {
        throw_if(++$created === 2, RuntimeException::class, 'Registration persistence failed');
    });
    $this->postJson('/api/v1/registration', $data)
        ->assertInternalServerError()->assertExactJson(['message' => 'No se ha podido completar la operación.']);

    $this->assertDatabaseMissing('users', ['email' => $data['email']]);
    $this->assertDatabaseCount('registrations', 0);
    $this->assertDatabaseCount('checkouts', 0);
    Notification::assertNothingSent();
    Event::assertNotDispatched(CheckoutCreated::class);
});

test('web registration is disabled', function (): void {
    $this->withoutToken();
    $data = $this->registrationData();

    $this->get('/register')->assertNotFound();
    $this->post('/register', $data)->assertNotFound();

    expect(User::query()->where('email', $data['email'])->exists())->toBeFalse();
    $this->assertGuest();
});

dataset('publicRoles', function (): array {
    return [
        'no role supplied' => [null],
        'customer' => ['customer'],
        'administrator' => ['admin'],
        'superadministrator' => ['superadmin'],
        'financial' => ['financial'],
        'staff' => ['staff'],
        'unknown role' => ['owner'],
        'array role' => [['admin']],
        'numeric role' => [1],
    ];
});

test('general api rate limit is thirty requests per minute', function (): void {
    $limiter = RateLimiter::limiter('api');
    $limit = $limiter(Request::create('/api/v1/registration'));

    expect($limit->maxAttempts)->toBe(30)
        ->and($limit->decaySeconds)->toBe(60);
});
