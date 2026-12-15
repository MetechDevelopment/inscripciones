<?php

namespace Tests\Feature;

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
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Multitenancy\Actions\MakeTenantCurrentAction;
use Spatie\Multitenancy\Models\Tenant;
use Tests\TestCase;

class RegistrationControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_reassign_creates_new_user_when_email_does_not_exist(): void
    {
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
        $this->assertSame($usersBefore + 1, User::query()->count());

        $registration->refresh();
        $this->assertSame($newUser->id, $registration->user_id);

        Notification::assertSentTo($newUser, RegistrationAsignedNotification::class);
    }

    public function test_reassign_uses_existing_user_and_does_not_create_duplicates(): void
    {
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
        $this->assertSame($usersBefore, User::query()->count());

        $registration->refresh();
        $this->assertSame($existingUser->id, $registration->user_id);

        Notification::assertSentTo($existingUser, RegistrationAsignedNotification::class);
    }

    public function test_status_deny_applies_checkout_transition_and_notifies_user_when_amount_is_positive(): void
    {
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

        $this->assertSame('denied', $checkout->status);
        Notification::assertSentTo($registrationUser, RegistrationDenied::class);
    }

    public function test_status_deny_denies_registration_directly_when_checkout_amount_is_zero(): void
    {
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

        $this->assertSame('denied', $registration->status);
        $this->assertSame('new', $checkout->status);
        Notification::assertSentTo($registrationUser, RegistrationDenied::class);
    }

    public function test_import_returns_validation_errors_when_required_file_is_missing(): void
    {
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
    }

    public function test_import_returns_danger_message_when_csv_headers_are_invalid(): void
    {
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
    }

    public function test_superadmin_can_import_one_hundred_registrations_when_the_api_mail_budget_is_exhausted(): void
    {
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
        $this->assertTrue(resolve(MailSafetyLimits::class)->reserveMail());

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
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $this->assertCount(100, $transport->messages());
        $this->assertDatabaseCount('registrations', $registrationsBefore + 100);
        $this->assertDatabaseCount('registration_acknowledgements', 100);
        $this->assertSame(1, MailSafetyCounter::query()->findOrFail('mail-minute')->hits);
        $this->assertSame(1, MailSafetyCounter::query()->findOrFail('mail-hour')->hits);
    }

    /**
     * @return array{0: User, 1: Registration}
     */
    private function createAdminAndRegistrationScenario(): array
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
