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
use Illuminate\Queue\Worker;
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
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Spatie\Multitenancy\Actions\MakeTenantCurrentAction;
use Spatie\Multitenancy\Models\Tenant;
use Tests\TestCase;

class PublicRegistrationSecurityTest extends TestCase
{
    private Campaign $campaign;

    protected function setUp(): void
    {
        parent::setUp();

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
        $this->assertNotNull($token);
        $this->withToken($token);

        $this->withHeaders([
            'User-Agent' => 'Registration test browser',
            'Referer' => 'https://events.example.test/form',
        ]);
    }

    use DatabaseTransactions;

    #[DataProvider('existingAccounts')]
    public function test_api_registration_preserves_existing_account_credentials(string $role, ?string $password): void
    {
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
        $this->assertSame($originalHash, $user->password);
        $this->assertSame($role, $user->role);
        $this->assertSame(1, User::query()->where('email', $user->email)->count());
    }

    public function test_api_registration_preserves_the_staff_account(): void
    {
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

        $this->assertSame($original, $user->fresh()->getAttributes());
    }

    public function test_api_registration_still_updates_allowed_fields_for_existing_customers(): void
    {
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
        $this->assertSame('ABC123', $user->tax_id);
        $this->assertSame('987654321', $user->phone);
        $this->assertSame('Test', $user->name);
        $this->assertSame('Registration', $user->last_name);
        $this->assertFalse($user->advertising);
        $this->assertSame(['original', 'new'], $user->data);
    }

    public static function existingAccounts(): array
    {
        return [
            'customer' => ['customer', 'original-password'],
            'administrator' => ['admin', 'original-password'],
            'superadministrator' => ['superadmin', 'original-password'],
            'financial' => ['financial', 'original-password'],
            'staff' => ['staff', 'original-password'],
            'customer without password' => ['customer', null],
        ];
    }

    #[DataProvider('publicRoles')]
    public function test_api_registration_creates_only_customers(mixed $role): void
    {
        $data = $this->registrationData();
        if ($role !== null) {
            $data['role'] = $role;
        }

        $response = $this->postJson('/api/v1/registration', $data)->assertOk();

        $user = User::query()->where('email', $data['email'])->firstOrFail();
        $response->assertContent('');
        $this->assertSame('customer', $user->role);
        $this->assertNull($user->password);
    }

    public function test_api_registration_does_not_require_a_password(): void
    {
        $data = $this->registrationData();
        unset($data['password'], $data['password_confirmation']);

        $response = $this->postJson('/api/v1/registration', $data)->assertOk();

        $user = User::query()->where('email', $data['email'])->firstOrFail();
        $response->assertContent('');
        $this->assertSame('customer', $user->role);
        $this->assertNull($user->password);
    }

    public function test_registration_with_an_automatic_action_returns_an_empty_200(): void
    {
        $data = $this->registrationData();
        Product::query()->where('public_id', $data['products'][0])->firstOrFail()->update(['first_action' => 'pay']);

        $this->postJson('/api/v1/registration', $data)
            ->assertOk()->assertContent('');

        $user = User::query()->where('email', $data['email'])->firstOrFail();
        $this->assertSame('paid', $user->checkouts()->sole()->status);
        $this->assertSame(1, $user->registrations()->count());
        Notification::assertSentTo($user, CheckoutPaid::class);
    }

    public function test_registration_returns_laravel_validation_errors_with_or_without_json_accept(): void
    {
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

            $this->assertIsString($response->json('message'));
            $this->assertSame(['message', 'errors'], array_keys($response->json()));
        }

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('registrations', 0);
        $this->assertDatabaseCount('checkouts', 0);
    }

    public function test_registration_validation_does_not_echo_submitted_personal_data(): void
    {
        $data = $this->registrationData();
        $data['email'] = 'private-invalid-email';
        $data['phone'] = 'private-phone';
        $data['company'] = 'Private company';

        $this->postJson('/api/v1/registration', $data)
            ->assertUnprocessable()->assertJsonValidationErrors(['email'])->assertDontSeeHtml($data['email'])->assertDontSeeHtml($data['phone'])->assertDontSeeHtml($data['company']);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('registrations', 0);
    }

    public function test_mail_budget_block_preserves_a_valid_registration(): void
    {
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
        $this->assertSame(1, Queue::size());
        $worker = resolve('queue.worker');
        $this->assertInstanceOf(Worker::class, $worker);
        $worker->runNextJob('database', 'default', new WorkerOptions);
        $this->assertSame(0, Queue::size());
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertDatabaseCount('registration_acknowledgements', 1);
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $this->assertCount(0, $transport->messages());
    }

    public function test_rate_limited_registration_returns_only_ko_and_preserves_retry_headers(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.123']);

        for ($attempt = 0; $attempt < 15; $attempt++) {
            $this->postJson('/api/v1/registration', [])
                ->assertUnprocessable()->assertJsonStructure(['message', 'errors']);
        }

        $this->postJson('/api/v1/registration', [])->assertTooManyRequests()->assertHeader('Retry-After')
            ->assertHeader('Content-Type', 'application/json')->assertContent('"KO"');
    }

    public function test_standalone_api_registration_is_disabled(): void
    {
        $this->withoutToken();
        $data = $this->registrationData();

        $this->postJson('/api/v1/register', $data)->assertNotFound();

        $this->assertDatabaseMissing('users', ['email' => $data['email']]);
    }

    public function test_user_and_multiple_products_are_registered_together_without_a_checkout_product_column(): void
    {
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
        $this->assertFalse(Schema::connection('tenant')->hasColumn('checkouts', 'product_id'));
        $this->assertArrayNotHasKey('product_id', $checkout->getAttributes());
        $this->assertSame([$first->id, $first->id, $second->id], $checkout->products()->orderBy('products.id')->pluck('products.id')->all());
        $this->assertSame($first->campaign_id, $checkout->campaign->id);
        $this->assertSame(3, $checkout->registrations()->count());
        $this->assertSame($user->id, $checkout->user_id);
        $this->assertEquals(70, $checkout->amount);
        foreach ([$first->id, $second->id] as $productId) {
            $this->assertDatabaseHas('registrations', [
                'user_id' => $user->id,
                'product_id' => $productId,
                'checkout_id' => $checkout->id,
                'type' => 'invitado',
                'promo' => 'INVITATION',
            ]);
        }
        $this->assertSame(['source' => 'api'], $checkout->registrations()->first()->metadata);
        Notification::assertSentTo($user, \App\Notifications\CheckoutCreated::class);
        Event::assertDispatched(CheckoutCreated::class);
    }

    public function test_email_selects_the_user_even_if_another_user_id_is_supplied(): void
    {
        $data = $this->registrationData();
        $other = User::factory()->create(['role' => 'customer']);
        $data['user_id'] = $other->id;

        $response = $this->postJson('/api/v1/registration', $data)->assertOk();

        User::query()->where('email', $data['email'])->firstOrFail();
        $response->assertContent('');
        $this->assertSame(0, $other->registrations()->count());
    }

    public function test_existing_profile_fields_not_sent_are_preserved(): void
    {
        $user = User::factory()->create([
            'role' => 'customer',
            'phone' => '123456789',
            'advertising' => true,
        ]);
        $data = $this->registrationData();
        $data['email'] = $user->email;
        unset($data['phone'], $data['advertising']);

        $this->postJson('/api/v1/registration', $data)->assertOk();

        $this->assertSame('123456789', $user->fresh()->phone);
        $this->assertTrue($user->fresh()->advertising);
    }

    public function test_registration_requires_email_even_when_user_id_is_supplied(): void
    {
        $user = User::factory()->create(['role' => 'customer']);
        $data = $this->registrationData();

        $this->postJson('/api/v1/registration', [
            'user_id' => $user->id,
            'products' => $data['products'],
        ])->assertUnprocessable()->assertJsonStructure(['message', 'errors']);

        $this->assertSame(1, User::query()->count());
        $this->assertSame(0, $user->registrations()->count());
    }

    #[DataProvider('invalidProducts')]
    public function test_invalid_products_do_not_create_a_user(mixed $products): void
    {
        $data = $this->registrationData();
        $data['products'] = $products;

        $this->postJson('/api/v1/registration', $data)
            ->assertUnprocessable()->assertJsonStructure(['message', 'errors']);

        $this->assertDatabaseMissing('users', ['email' => $data['email']]);
        $this->assertDatabaseCount('checkouts', 0);
        $this->assertDatabaseCount('registrations', 0);
        Notification::assertNothingSent();
    }

    public static function invalidProducts(): array
    {
        return [
            'empty' => [[]],
            'missing' => [null],
            'not an array' => ['invalid'],
            'unknown product' => [['01j00000000000000000000000']],
            'malformed id' => [[['id' => 1]]],
        ];
    }

    public function test_legacy_numeric_product_ids_reject_the_entire_registration(): void
    {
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
    }

    public function test_expired_products_reject_the_entire_new_user_registration(): void
    {
        $data = $this->registrationData();
        $data['products'][] = $this->product(-60)->public_id;

        $this->postJson('/api/v1/registration', $data)
            ->assertUnprocessable()->assertJsonStructure(['message', 'errors']);

        $this->assertDatabaseMissing('users', ['email' => $data['email']]);
        $this->assertDatabaseCount('registrations', 0);
        $this->assertDatabaseCount('checkouts', 0);
    }

    public function test_product_limits_use_the_existing_user_found_by_email(): void
    {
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
        $this->assertNull(User::query()->first()->company);
    }

    public function test_repeated_products_cannot_exceed_the_limit_for_a_new_user(): void
    {
        $data = $this->registrationData();
        Product::query()->where('public_id', $data['products'][0])->firstOrFail()->update(['max_quantity' => 1]);
        $data['products'][] = $data['products'][0];

        $this->postJson('/api/v1/registration', $data)
            ->assertUnprocessable()->assertJsonStructure(['message', 'errors']);

        $this->assertDatabaseMissing('users', ['email' => $data['email']]);
        $this->assertDatabaseCount('registrations', 0);
        $this->assertDatabaseCount('checkouts', 0);
    }

    public function test_persistence_failure_rolls_back_the_user_checkout_and_all_registrations(): void
    {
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
    }

    public function test_web_registration_is_disabled(): void
    {
        $this->withoutToken();
        $data = $this->registrationData();

        $this->get('/register')->assertNotFound();
        $this->post('/register', $data)->assertNotFound();

        $this->assertFalse(User::query()->where('email', $data['email'])->exists());
        $this->assertGuest();
    }

    public static function publicRoles(): array
    {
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
    }

    public function test_general_api_rate_limit_is_thirty_requests_per_minute(): void
    {
        $limiter = RateLimiter::limiter('api');
        $limit = $limiter(Request::create('/api/v1/registration'));

        $this->assertSame(30, $limit->maxAttempts);
        $this->assertSame(60, $limit->decaySeconds);
    }

    private function product(int $seconds): Product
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

    private function registrationData(): array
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
