<?php

namespace Tests\Feature;

use App\Livewire\Registration\Table as RegistrationTable;
use App\Models\Campaign;
use App\Models\Checkout;
use App\Models\Client;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LivewireRegistrationTableTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_table_component_can_be_rendered_by_alias(): void
    {
        $product = $this->createProduct();
        $user = User::factory()->create([
            'email' => 'attendee@example.com',
            'role' => 'customer',
        ]);

        $checkout = Checkout::query()->create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'amount' => 50,
            'quantity' => 1,
            'method' => 'card',
            'token' => 'lw-token',
            'status' => 'new',
            'tpv' => null,
        ]);

        Registration::query()->create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'checkout_id' => $checkout->id,
            'status' => 'new',
            'type' => 'asistente',
            'metadata' => [],
            'promo' => null,
            'asigned' => false,
        ]);

        $this->assertTrue(Checkout::query()->whereHas('products', function (Builder $query) use ($product): void {
            $query->where('products.id', $product->id);
        })->exists());
        $this->assertTrue(Campaign::query()->whereKey($product->campaign_id)->whereHas('products')->exists());
        $this->assertTrue(User::query()->whereKey($user->id)->whereHas('registrations')->exists());

        Livewire::test('registration.table', ['product' => $product])
            ->assertSee('attendee@example.com');

        $template = $checkout->registrations()->firstOrFail();
        $template->replicate()->fill(['type' => 'vip'])->save();
        $other = User::factory()->create(['email' => 'another@example.com']);
        $template->replicate()->fill(['user_id' => $other->id])->save();
        for ($i = 0; $i < 50; $i++) {
            $template->replicate()->save();
        }

        $table = Livewire::test(RegistrationTable::class, ['product' => $product])
            ->set('type', 'asistente')->set('search', 'attendee@example.com')
            ->set('selectedAllRegistrations', true)
            ->assertSee('Seleccionar los 51 resultados');
        $this->assertCount(50, $table->get('selectedRegistrations'));
        $table->call('gotoPage', 2)->assertSet('selectedRegistrations', [])
            ->set('selectedAllRegistrations', true)->assertSet('selectedRegistrations', [$template->id])
            ->call('selectAllResults');
        $this->assertCount(51, $table->get('selectedRegistrations'));
        $table->assertSee('53 entradas')->set('search', 'another@example.com')->assertSet('selectedRegistrations', [])
            ->set('selectedAllRegistrations', true)->assertSet('selectedRegistrations', [$other->registrations()->firstOrFail()->id]);

    }

    public function test_registration_details_show_each_metadata_entry_on_its_own_line(): void
    {
        $product = $this->createProduct();
        $registration = $this->createRegistration($product, 'new');
        $registration->update(['metadata' => [
            'Preferencia' => 'Menú vegetariano',
            'Cantidad' => 0,
            'Confirmado' => false,
            'Pendiente' => null,
            'Opciones' => ['Taller', 'Café'],
            'Perfil' => ['idioma' => 'es'],
            '<script>clave</script>' => '<script>alert(1)</script>',
        ]]);

        Livewire::test(RegistrationTable::class, ['product' => $product])
            ->assertSeeHtml('Preferencia: Menú vegetariano</p>')
            ->assertSeeHtml('Cantidad: 0</p>')
            ->assertSeeHtml('Confirmado: false</p>')
            ->assertSeeHtml('Pendiente: null</p>')
            ->assertSeeHtml('Opciones: [&quot;Taller&quot;,&quot;Café&quot;]</p>')
            ->assertSeeHtml('Perfil: {&quot;idioma&quot;:&quot;es&quot;}</p>')
            ->assertSee('<script>clave</script>: <script>alert(1)</script>')
            ->assertDontSeeHtml('<script>alert(1)</script>')
            ->assertDontSeeHtml('<script>clave</script>');
    }

    #[DataProvider('bulkActions')]
    public function test_mixed_state_selection_blocks_every_bulk_action(string $action, float $amount): void
    {
        Notification::fake();
        $product = $this->createProduct();
        $new = $this->createRegistration($product, 'new', $amount);
        $paid = $this->createRegistration($product, 'paid', $amount);
        $selection = [$new->id, $paid->id];

        $table = Livewire::test(RegistrationTable::class, ['product' => $product])
            ->set('selectedRegistrations', $selection)
            ->assertSee('Selecciona un único estado.')
            ->assertSeeHtml('--color-yellow-400')
            ->assertSeeHtml('data-slot="heading"')
            ->assertDontSeeHtml('wire:click="acceptRegistrations"')
            ->assertDontSeeHtml('wire:click="denyRegistrations"')
            ->assertDontSeeHtml('wire:click="verifyRegistrations"')
            ->call($action)
            ->assertSet('selectedRegistrations', $selection)
            ->assertSee('Selecciona un único estado.');

        $this->assertSame('new', $new->fresh()->status);
        $this->assertSame('paid', $paid->fresh()->status);
        $this->assertSame('new', $new->checkout->fresh()->status);
        $this->assertSame('paid', $paid->checkout->fresh()->status);
        Notification::assertNothingSent();

        $table->set('selectedAllRegistrations', true)
            ->assertSee('Selecciona un único estado.')
            ->call('selectAllResults')
            ->assertSee('Selecciona un único estado.')
            ->set('selectedRegistrations', [$new->id])
            ->assertDontSee('Selecciona un único estado.')
            ->assertSeeHtml('wire:click="acceptRegistrations"');
    }

    public static function bulkActions(): array
    {
        return [
            ['acceptRegistrations', 50],
            ['denyRegistrations', 50],
            ['verifyRegistrations', 50],
            ['acceptRegistrations', 0],
            ['denyRegistrations', 0],
            ['verifyRegistrations', 0],
        ];
    }

    #[DataProvider('selectionStates')]
    public function test_bulk_buttons_match_the_selected_state(string $status, float $amount, array $actions): void
    {
        $product = $this->createProduct();
        $registration = $this->createRegistration($product, $status, $amount);
        $table = Livewire::test(RegistrationTable::class, ['product' => $product])
            ->set('selectedRegistrations', [$registration->id]);

        foreach (['accept', 'deny', 'verify'] as $action) {
            $attribute = 'wire:click="'.$action.'Registrations"';
            if (in_array($action, $actions, true)) {
                $table->assertSeeHtml($attribute);
            } else {
                $table->assertDontSeeHtml($attribute);
            }
        }
    }

    public static function selectionStates(): array
    {
        return [
            'new paid' => ['new', 50, ['accept', 'deny']],
            'new free' => ['new', 0, ['accept', 'deny']],
            'denied paid' => ['denied', 50, ['accept']],
            'accepted paid' => ['accepted', 50, []],
            'pending paid' => ['pending', 50, ['verify']],
            'completed paid' => ['paid', 50, ['verify']],
            'completed free' => ['paid', 0, ['deny', 'verify']],
            'verified paid' => ['verified', 50, []],
            'cancelled paid' => ['cancelled', 50, []],
        ];
    }

    public function test_unavailable_action_is_blocked_even_when_called_directly(): void
    {
        Notification::fake();
        $product = $this->createProduct();
        $registration = $this->createRegistration($product, 'pending');

        Livewire::test(RegistrationTable::class, ['product' => $product])
            ->set('selectedRegistrations', [$registration->id])
            ->call('acceptRegistrations')
            ->assertSee('Esta acción no está disponible para el estado actual');

        $this->assertSame('pending', $registration->fresh()->status);
        $this->assertSame('pending', $registration->checkout->fresh()->status);
        Notification::assertNothingSent();
    }

    public function test_selection_is_rechecked_if_a_status_changes_after_filtering(): void
    {
        Notification::fake();
        $product = $this->createProduct();
        $first = $this->createRegistration($product, 'new');
        $second = $this->createRegistration($product, 'new');
        $table = Livewire::test(RegistrationTable::class, ['product' => $product])
            ->set('status', 'new')
            ->set('selectedRegistrations', [$first->id, $second->id]);

        $second->update(['status' => 'paid']);
        $second->checkout->update(['status' => 'paid']);

        $table->call('acceptRegistrations')
            ->assertSee('Selecciona un único estado.');

        $this->assertSame('new', $first->fresh()->status);
        $this->assertSame('new', $first->checkout->fresh()->status);
        $this->assertSame('paid', $second->fresh()->status);
        Notification::assertNothingSent();
    }

    public function test_homogeneous_selection_can_be_verified(): void
    {
        $product = $this->createProduct();
        $first = $this->createRegistration($product, 'paid');
        $second = $this->createRegistration($product, 'paid');

        Livewire::test(RegistrationTable::class, ['product' => $product])
            ->set('selectedRegistrations', [$first->id, $second->id])
            ->call('verifyRegistrations')
            ->assertSet('selectedRegistrations', [])
            ->assertSee('Se verificaron 2 inscripciones');

        $this->assertSame('verified', $first->fresh()->status);
        $this->assertSame('verified', $second->fresh()->status);
    }

    private function createRegistration(Product $product, string $status, float $amount = 50): Registration
    {
        $user = User::factory()->create(['role' => 'customer']);
        $checkout = Checkout::query()->create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'amount' => $amount,
            'quantity' => 1,
            'method' => 'card',
            'token' => fake()->uuid(),
            'status' => $status,
        ]);

        return Registration::query()->create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'checkout_id' => $checkout->id,
            'status' => $status,
            'type' => 'asistente',
            'metadata' => [],
            'asigned' => false,
        ]);
    }

    private function createProduct(): Product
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
            'folder' => 'campaign',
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

        return Product::query()->create([
            'product_id' => 'SKU-LW-001',
            'name' => 'Evento Livewire',
            'description' => 'Desc',
            'price' => 50,
            'mode' => 'presencial',
            'place' => 'Madrid',
            'start_date' => now()->addDays(5),
            'end_date' => now()->addDays(6),
            'campaign_id' => $campaign->id,
            'first_action' => null,
            'max_quantity' => 0,
        ]);
    }
}
