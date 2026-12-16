<?php

namespace Tests\Feature;

use App\Exports\Registrations;
use App\Models\Campaign;
use App\Models\Checkout;
use App\Models\Client;
use App\Models\MailSafetyCounter;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Registration;
use App\Models\User;
use App\Notifications\RegistrationAsigned as RegistrationAsignedNotification;
use App\Notifications\RegistrationDenied;
use App\Services\MailSafetyLimits;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Assert;
use Spatie\Multitenancy\Actions\MakeTenantCurrentAction;
use Spatie\Multitenancy\Models\Tenant;
use Tests\TestCase;

abstract class RegistrationControllerTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: User, 1: Registration}
     */
    protected function createAdminAndRegistrationScenario(): array
    {
        $client = Client::query()->create([
            'name' => 'Unidad Editorial',
            'slug' => 'unidadeditorial',
        ]);

        $now = now();

        $partnerId = DB::table('partners')->insertGetId([
            'name' => 'Expansion',
            'image' => 'logo.svg',
            'merchant_code' => '999008881',
            'merchant_key' => 'testkey',
            'corporation' => 'UE',
            'legal' => 'Legal text',
            'slug' => 'expansion',
            'privacy' => 'Privacy text',
            'legal_name' => 'Unidad Editorial SA',
            'bank_name' => 'Bank',
            'bank_account' => '12345678',
            'iban' => 'ES7620770024003102575766',
            'bic' => 'CAHMESMMXXX',
            'cookies' => null,
            'client_id' => $client->id,
            'url' => 'expansion.com.test',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $partner = Partner::query()->findOrFail($partnerId);

        $campaignId = DB::table('campaigns')->insertGetId([
            'public_id' => strtolower((string) Str::ulid()),
            'name' => 'Campaign',
            'folder' => 'sostenible',
            'image' => null,
            'partner_id' => $partner->id,
            'mailer' => 'smtp',
            'from_address' => 'noreply@example.com',
            'from_name' => 'Campaign',
            'url' => 'https://inscripciones.expansion.com.test',
            'short_name' => 'CMP',
            'conditions' => 'Condiciones',
            'legal' => 'Legal',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $campaign = Campaign::query()->findOrFail($campaignId);

        $product = Product::query()->create([
            'product_id' => 'SKU-REG',
            'name' => 'Evento Registro',
            'description' => 'Desc',
            'price' => 120,
            'mode' => 'presencial',
            'place' => 'Madrid',
            'start_date' => now()->addDays(5),
            'end_date' => now()->addDays(6),
            'campaign_id' => $campaign->id,
            'first_action' => null,
            'max_quantity' => 0,
        ]);

        /** @var User $admin */
        $admin = User::factory()->create([
            'role' => 'admin',
            'password' => Hash::make('password'),
        ]);

        $user = User::factory()->create([
            'role' => 'customer',
            'password' => Hash::make('password'),
        ]);

        $checkout = Checkout::query()->create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'amount' => 120,
            'quantity' => 1,
            'method' => 'card',
            'token' => 'registration-reassign-token',
            'status' => 'new',
            'tpv' => null,
        ]);

        $registration = Registration::query()->create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'checkout_id' => $checkout->id,
            'status' => 'new',
            'type' => 'asistente',
            'metadata' => [],
            'promo' => null,
            'asigned' => false,
        ]);

        return [$admin, $registration];
    }
}

pest()->extend(RegistrationControllerTest::class);

test('registration export formats stored payment dates and falls back to the registration date', function (?string $paidAt, string $expectedDate): void {
    $registration = new Registration;
    $registration->forceFill([
        'status' => 'paid',
        'type' => 'asistente',
        'metadata' => [],
        'created_at' => '2027-01-02 09:00:00',
    ]);
    $registration->setRelation('checkout', new Checkout(['paid_at' => $paidAt]));
    $registration->setRelation('user', new User([
        'name' => 'Ana',
        'last_name' => 'Cliente',
        'email' => 'ana@example.com',
        'advertising' => false,
    ]));
    $originalLocale = Date::getLocale();
    Date::setLocale('en');

    try {
        $rows = (new Registrations(new Collection([$registration])))->array();

        expect($rows)->toHaveCount(1)
            ->and($rows[0]['fecha'])->toBe($expectedDate)
            ->and($rows[0]['nombre'])->toBe('Ana Cliente')
            ->and($rows[0]['email'])->toBe('ana@example.com');
    } finally {
        Date::setLocale($originalLocale);
    }
})->with([
    'stored payment date' => ['2027-01-05 10:30:00', '05 Jan 2027 10:30'],
    'unpaid registration' => [null, '02 Jan 2027 09:00'],
]);

test('reassign creates new user when email does not exist', function (): void {
    Notification::fake();

    [$admin, $registration] = $this->createAdminAndRegistrationScenario();

    $usersBefore = User::query()->count();

    $response = $this
        ->actingAsWebUser($admin)
        ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
        ->from('/registrations')
        ->post(route('registrations.reassign', ['registration' => $registration]), [
            'name' => 'Nuevo',
            'last_name' => 'Titular',
            'email' => 'nuevo.titular@example.com',
            'company' => 'UE',
            'position' => 'Director',
        ]);

    $response->assertRedirect('/registrations');

    $newUser = User::query()->where('email', 'nuevo.titular@example.com')->firstOrFail();
    expect(User::query()->count())->toBe($usersBefore + 1);

    $registration->refresh();
    expect($registration->user_id)->toBe($newUser->id);

    Notification::assertSentTo($newUser, RegistrationAsignedNotification::class);
});

test('reassign uses existing user and does not create duplicates', function (): void {
    Notification::fake();

    [$admin, $registration] = $this->createAdminAndRegistrationScenario();

    $existingUser = User::factory()->create([
        'role' => 'customer',
        'name' => 'Existente',
        'last_name' => 'Usuario',
        'email' => 'existente@example.com',
        'password' => Hash::make('password'),
    ]);

    $usersBefore = User::query()->count();

    $response = $this
        ->actingAsWebUser($admin)
        ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
        ->from('/registrations')
        ->post(route('registrations.reassign', ['registration' => $registration]), [
            'name' => 'Nombre Ignorado',
            'last_name' => 'Apellido Ignorado',
            'email' => $existingUser->email,
            'company' => 'UE',
            'position' => 'Director',
        ]);

    $response->assertRedirect('/registrations');

    expect(User::query()->count())->toBe($usersBefore);

    $registration->refresh();
    expect($registration->user_id)->toBe($existingUser->id);

    Notification::assertSentTo($existingUser, RegistrationAsignedNotification::class);
});

test('status deny applies checkout transition and notifies user when amount is positive', function (): void {
    Notification::fake();

    [$admin, $registration] = $this->createAdminAndRegistrationScenario();

    $registration->checkout()->update([
        'status' => 'new',
        'amount' => 120,
    ]);

    $response = $this
        ->actingAsWebUser($admin)
        ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
        ->from('/registrations')
        ->post(route('registrations.update-status', ['registration' => $registration]), [
            'action' => 'deny',
        ]);

    $response->assertRedirect('/registrations');

    $registration->refresh();
    $checkout = $registration->checkout()->firstOrFail();
    $checkout->refresh();

    $registrationUser = $registration->user()->firstOrFail();

    expect($checkout->status)->toBe('denied');
    Notification::assertSentTo($registrationUser, RegistrationDenied::class);
});

test('status deny denies registration directly when checkout amount is zero', function (): void {
    Notification::fake();

    [$admin, $registration] = $this->createAdminAndRegistrationScenario();

    $registration->checkout()->update([
        'status' => 'new',
        'amount' => 0,
    ]);

    $response = $this
        ->actingAsWebUser($admin)
        ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
        ->from('/registrations')
        ->post(route('registrations.update-status', ['registration' => $registration]), [
            'action' => 'deny',
        ]);

    $response->assertRedirect('/registrations');

    $registration->refresh();
    $checkout = $registration->checkout()->firstOrFail();
    $checkout->refresh();

    $registrationUser = $registration->user()->firstOrFail();

    expect($registration->status)->toBe('denied')
        ->and($checkout->status)->toBe('new');
    Notification::assertSentTo($registrationUser, RegistrationDenied::class);
});

test('import returns validation errors when required file is missing', function (): void {
    [$admin, $registration] = $this->createAdminAndRegistrationScenario();

    $response = $this
        ->actingAsWebUser($admin)
        ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
        ->from('/registrations')
        ->post(route('registrations.import'), [
            'product_id' => $registration->product_id,
        ]);

    $response->assertFound();
    $response->assertSessionHasErrors(['import']);
});

test('import returns danger message when csv headers are invalid', function (): void {
    [$admin, $registration] = $this->createAdminAndRegistrationScenario();

    $csv = "foo,bar,baz\none,two,three\n";

    $response = $this
        ->actingAsWebUser($admin)
        ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
        ->from('/registrations')
        ->post(route('registrations.import'), [
            'product_id' => $registration->product_id,
            'import' => UploadedFile::fake()->createWithContent('invalid.csv', $csv),
        ]);

    $response->assertFound();
    $response->assertSessionHas('danger');
});

test('superadmin can import one hundred registrations when the api mail budget is exhausted', function (): void {
    $this->freezeTime();
    Storage::fake('local');
    [$admin, $registration] = $this->createAdminAndRegistrationScenario();
    $this->removeLegacyCheckoutProductColumn();
    Schema::table('checkouts', function (Blueprint $table): void {
        $table->string('method')->default('')->change();
    });
    $admin->update(['role' => 'superadmin']);
    $admin->refresh();

    $product = $registration->product;
    $product->update(['price' => 0, 'max_quantity' => 1]);
    $product->campaign->update(['folder' => 'luxury', 'mailer' => 'array']);
    Tenant::current()->save();
    resolve(MakeTenantCurrentAction::class)->execute(Tenant::current());
    config(['mail_limits.mail_per_minute' => 1, 'mail_limits.mail_per_hour' => 1]);
    expect(resolve(MailSafetyLimits::class)->reserveMail())->toBeTrue();

    $registrationsBefore = Registration::query()->count();
    $csv = "name,last_name,email,type\n";
    for ($i = 0; $i < 100; $i++) {
        $csv .= "Imported,Attendee,imported{$i}@example.test,asistente\n";
    }

    $this->actingAsWebUser($admin)->from('/registrations')->post(route('registrations.import'), [
        'product_id' => $product->id,
        'import' => UploadedFile::fake()->createWithContent('attendees.csv', $csv),
    ])->assertRedirect('/registrations')->assertSessionHas('success')->assertSessionMissing('danger');

    $transport = Mail::mailer('array')->getSymfonyTransport();
    Assert::assertInstanceOf(ArrayTransport::class, $transport);
    expect($transport->messages())->toHaveCount(100);
    $this->assertDatabaseCount('registrations', $registrationsBefore + 100);
    $this->assertDatabaseCount('registration_acknowledgements', 100);
    expect(MailSafetyCounter::query()->findOrFail('mail-minute')->hits)->toBe(1)
        ->and(MailSafetyCounter::query()->findOrFail('mail-hour')->hits)->toBe(1);
});
