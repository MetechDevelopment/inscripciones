<?php

namespace Tests\Feature;

use App\Http\Middleware\Admin;
use App\Http\Requests\UpdateInvoiceBillingRequest;
use App\Livewire\Invoices\Table as InvoiceTable;
use App\Models\Address;
use App\Models\Checkout;
use App\Models\Invoice;
use App\Models\User;
use App\Notifications\InvoiceCreated;
use App\View\Components\Invoices\Table;
use Carbon\CarbonInterface;
use DOMDocument;
use DOMXPath;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use PHPUnit\Framework\Assert;
use Spatie\Multitenancy\Models\Tenant;
use Tests\TestCase;
use Throwable;

/**
 * Feature tests for the invoice billing edit contract (T3).
 *
 * @phpstan-type BillingAddress array{name: string|null, tax_type: string|null, tax_id: string|null, street: string|null, street_number: string|null, zip: string|null, city: string|null, state: string|null, country: string|null, ofcont: string|null, gestor: string|null, untram: string|null}
 *
 * Persistence-free tests exercise the validation rules, the admin gate and
 * the pending/billed table contract using in-memory models only, so they run
 * (and pass) even when the tenant database is unavailable.
 *
 * The route/persistence tests run against the dedicated MySQL tenant test
 * database configured by the test application bootstrap. RefreshDatabase
 * owns the migration and transaction lifecycle; requireTenantDatabase() only
 * verifies that the isolated tenant schema is available.
 */
abstract class InvoiceBillingTest extends TestCase
{
    use RefreshDatabase;

    protected int $testProductId = 1;

    // ------------------------------------------------------------------
    // Fixtures and helpers
    // ------------------------------------------------------------------

    /**
     * Confirm that the isolated MySQL tenant created by the test bootstrap is ready.
     * RefreshDatabase owns migration and transaction cleanup for this class.
     */
    protected function requireTenantDatabase(): void
    {
        if (! Tenant::checkCurrent()) {
            self::markTestSkipped(
                'Tenant database unavailable; the isolated test tenant was not bound.'
            );
        }

        $this->withServerVariables([
            'HTTP_HOST' => 'inscripciones.expansion.com.test',
        ]);

        try {
            if (! DB::connection('tenant')->getSchemaBuilder()->hasTable('migrations')) {
                self::markTestSkipped(
                    'Tenant database unavailable; isolated tenant migrations did not run.'
                );
            }
        } catch (Throwable $throwable) {
            self::markTestSkipped(sprintf(
                'Tenant database unavailable; isolated MySQL setup failed. %s: %s',
                get_class($throwable),
                $throwable->getMessage()
            ));
        }
    }

    protected function createAddress(User $user): Address
    {
        return Address::query()->forceCreate(array_merge($this->addressOriginalAttributes(), [
            'user_id' => $user->id,
        ]));
    }

    /** @return BillingAddress */
    protected function addressOriginalAttributes(): array
    {
        return [
            'name' => 'Pagador Original',
            'tax_type' => 'NIF',
            'tax_id' => '12345678Z',
            'street' => 'Calle Original',
            'street_number' => '1',
            'zip' => '28001',
            'city' => 'Madrid',
            'state' => 'Madrid',
            'country' => 'ES',
            'ofcont' => null,
            'gestor' => null,
            'untram' => null,
        ];
    }

    /** @param BillingAddress $attributes */
    protected function assertAddressRow(int $addressId, array $attributes): void
    {
        $address = Address::query()->find($addressId);

        $this->assertNotNull($address, 'Expected the fixture address row to exist.');
        expect($address->name)->toBe($attributes['name'])
            ->and($address->tax_type)->toBe($attributes['tax_type'])
            ->and($address->tax_id)->toBe($attributes['tax_id'])
            ->and($address->street)->toBe($attributes['street'])
            ->and($address->getAttribute('street_number'))->toBe($attributes['street_number'])
            ->and($address->zip)->toBe($attributes['zip'])
            ->and($address->city)->toBe($attributes['city'])
            ->and($address->state)->toBe($attributes['state'])
            ->and($address->country)->toBe($attributes['country']);
    }

    protected function createPendingInvoice(): Invoice
    {
        $user = User::factory()->create(['role' => 'customer']);
        $address = $this->createAddress($user);
        $checkout = $this->createCheckout($user, 100);

        return $this->createInvoice($checkout->id, $address->id);
    }

    protected function createCheckout(User $user, float $amount): Checkout
    {
        $attributes = [
            'user_id' => $user->id,
            'amount' => $amount,
            'quantity' => 1,
            'method' => 'card',
            'token' => 'billing-test-token',
            'status' => 'paid',
        ];

        // Older migration history still creates this column, while the
        // deployed tenant schema uses checkout_product instead.
        if (Schema::connection('tenant')->hasColumn('checkouts', 'product_id')) {
            $attributes['product_id'] = $this->testProductId++;
        }

        return Checkout::query()->forceCreate($attributes);
    }

    /** @param array{billed_at?: CarbonInterface|null, number?: string|null, to_bill?: bool} $attributes */
    protected function createInvoice(int $checkoutId, int $addressId, array $attributes = []): Invoice
    {
        return Invoice::query()->forceCreate(array_merge([
            'checkout_id' => $checkoutId,
            'address_id' => $addressId,
            'to_bill' => true,
        ], $attributes));
    }

    /**
     * @param  array{name?: string|null, tax_type?: string|null, tax_id?: string|null, street?: string|null, street_number?: string|null, zip?: string|null, city?: string|null, state?: string|null, country?: string|null, ofcont?: string|null, gestor?: string|null, untram?: string|null}  $overrides
     * @return BillingAddress
     */
    protected function billingPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Pagador Actualizado',
            'tax_type' => 'NIF',
            'tax_id' => '87654321X',
            'street' => 'Calle Nueva',
            'street_number' => '22',
            'zip' => '28002',
            'city' => 'Madrid',
            'country' => 'ES',
            'state' => 'Madrid',
            'ofcont' => 'A1',
            'gestor' => 'G1',
            'untram' => 'U1',
        ], $overrides);
    }

    /** @param array<string, string|null> $data */
    protected function validatorWithRequestRules(array $data): \Illuminate\Contracts\Validation\Validator
    {
        $request = new UpdateInvoiceBillingRequest;
        $request->merge($data);

        return Validator::make($data, $request->rules());
    }

    protected function errorsFor(\Illuminate\Contracts\Validation\Validator $validator): string
    {
        return implode('; ', $validator->errors()->all());
    }

    /**
     * Render the invoices table component exactly as the index does, so the
     * public component data (toggle, editable) resolution is exercised.
     *
     * @param  Collection<int, Invoice>  $invoices
     */
    protected function renderInvoicesTable(Collection $invoices, bool $editable): string
    {
        $component = new Table($invoices, $editable);

        $view = $component->resolveView();
        Assert::assertInstanceOf(View::class, $view);

        return $view->with([
            'invoices' => $invoices,
            'editable' => $editable,
        ])->render();
    }

    /**
     * Build an in-memory invoice graph ready for table rendering without
     * touching the database. Non-fillable attributes (id, number,
     * billed_at) are applied with setAttribute so Eloquent accessors and
     * Blade can see them.
     *
     * @param  array{id?: int, number?: string|null, billed_at?: CarbonInterface|null}  $attributes
     */
    protected function inMemoryInvoice(array $attributes = []): Invoice
    {
        $user = new User([
            'name' => 'Ana',
            'last_name' => 'Cliente',
            'email' => 'ana@example.com',
        ]);

        $products = collect([]);

        $checkout = new Checkout([
            'amount' => 150.00,
            'method' => 'card',
            'status' => 'paid',
        ]);
        $checkout->setAttribute('id', 7);
        $checkout->setAttribute('created_at', now());
        $checkout->setRelation('user', $user);
        $checkout->setRelation('products', $products);

        $invoice = new Invoice;

        foreach ($attributes as $key => $value) {
            $invoice->setAttribute($key, $value);
        }

        $invoice->setAttribute('to_bill', true);
        $invoice->setRelation('checkout', $checkout);
        $invoice->setRelation('address', new Address([
            'name' => 'Pagador Tabla',
            'tax_type' => 'NIF',
            'tax_id' => '12345678Z',
            'street' => 'Calle Tabla',
            'street_number' => '3',
            'zip' => '28003',
            'city' => 'Madrid',
            'state' => 'Madrid',
            'country' => 'ES',
        ]));

        return $invoice;
    }
}

pest()->extend(InvoiceBillingTest::class);

test('invoice import only bills rows with a valid date', function (string $date, ?string $expectedNumber, ?string $expectedDate): void {
    Storage::fake('local');
    Notification::fake();
    $admin = User::factory()->create(['role' => 'admin']);
    $invoice = $this->createPendingInvoice();
    $csv = "Compra;Factura;Fecha;Importe\n{$invoice->checkout_id};F2027-001;{$date};100\n";

    $response = $this->actingAsWebUser($admin)
        ->from('/invoices')
        ->post(route('invoices.import'), [
            'import' => UploadedFile::fake()->createWithContent('invoices.csv', $csv),
        ])
        ->assertRedirect('/invoices');

    $invoice->refresh();
    expect($invoice->number)->toBe($expectedNumber)
        ->and($invoice->getRawOriginal('billed_at'))->toBe($expectedDate);

    if ($expectedNumber === null) {
        $response->assertSessionHas('danger', '<strong>Errores en el archivo</strong>:<br />Compra '.$invoice->checkout_id.' con precio 100<br />');
        Notification::assertNothingSent();
    } else {
        Notification::assertSentTo($invoice->checkout->user, InvoiceCreated::class);
    }
})->with([
    'valid date' => ['2027-01-05 10:30:00', 'F2027-001', '2027-01-05 10:30:00'],
    'invalid date leaves the invoice unbilled' => ['not-a-date', null, null],
]);

// ------------------------------------------------------------------
// Validation contract (no database required)
// ------------------------------------------------------------------
test('update invoice billing accepts valid payloads for every tax type', function (): void {
    $cases = [
        'NIF' => '87654321X',
        'NIE' => 'X0123456S',
        'CIF' => 'A12345674',
        'Pasaporte' => 'AB123456',
        'Extranjero' => 'EXT-123456',
    ];

    foreach ($cases as $taxType => $taxId) {
        $validator = $this->validatorWithRequestRules($this->billingPayload([
            'tax_type' => $taxType,
            'tax_id' => $taxId,
        ]));

        $this->assertFalse(
            $validator->fails(),
            sprintf('Expected valid billing payload with tax_type %s to pass: ', $taxType).$this->errorsFor($validator)
        );
    }
});

test('update invoice billing rejects missing required billing fields', function (): void {
    $validator = $this->validatorWithRequestRules([]);

    expect($validator->fails())->toBeTrue();

    foreach (['name', 'tax_type', 'tax_id', 'street', 'street_number', 'zip', 'city', 'country', 'state'] as $field) {
        $this->assertTrue(
            $validator->errors()->has($field),
            sprintf('Expected a validation error for missing required field [%s].', $field)
        );
    }
});

test('update invoice billing rejects invalid tax and required data', function (): void {
    $validator = $this->validatorWithRequestRules($this->billingPayload([
        'name' => null, // required
        'tax_id' => '12345678X', // wrong NIF control letter
    ]));

    expect($validator->fails())->toBeTrue();
    $this->assertTrue($validator->errors()->has('name'), 'Expected an error for the missing payer name.');
    $this->assertTrue($validator->errors()->has('tax_id'), 'Expected an error for the invalid NIF letter.');

    $validator = $this->validatorWithRequestRules($this->billingPayload([
        'tax_type' => 'Licencia', // not in the allowed tax types
    ]));

    expect($validator->fails())->toBeTrue();
    $this->assertTrue($validator->errors()->has('tax_type'), 'Expected an error for an unknown tax type.');

    $validator = $this->validatorWithRequestRules($this->billingPayload([
        'country' => 'ESP', // country must be at most 2 characters
    ]));

    expect($validator->fails())->toBeTrue();
    $this->assertTrue($validator->errors()->has('country'), 'Expected an error for an oversized country code.');
});

// ------------------------------------------------------------------
// Admin gate (no database required)
// ------------------------------------------------------------------
test('admin middleware allows admin financial and superadmin roles', function (): void {
    foreach (['admin', 'financial', 'superadmin'] as $role) {
        $this->actingAs(new User(['role' => $role]));

        $response = (new Admin)->handle(Request::create('/invoices'), function (): Response {
            return new Response('passed-through');
        });

        $this->assertSame(
            'passed-through',
            $response->getContent(),
            sprintf('Expected the [%s] role to be allowed through the admin gate.', $role)
        );
    }
});

test('admin middleware redirects other roles to login', function (): void {
    $this->actingAs(new User(['role' => 'customer']));

    $response = (new Admin)->handle(Request::create('/invoices'), function (): Response {
        return new Response('passed-through');
    });

    expect($response->isRedirect(route('login')))->toBeTrue();
    $this->assertFalse(auth()->check(), 'Expected the non-admin user to be logged out.');
});

// ------------------------------------------------------------------
// Pending/billed table contract (no database required)
// ------------------------------------------------------------------
test('invoice table displays verified purchases as paid', function (): void {
    foreach ([
        'paid' => ['Pagada', 'text-green-800'],
        'verified' => ['Pagada', 'text-green-800'],
        'pending' => ['Pendiente', 'text-amber-700'],
        'processing' => ['Pendiente', 'text-amber-700'],
        'cancelled' => ['Cancelada', 'text-red-700'],
    ] as $status => [$label, $class]) {
        foreach ([true, false] as $editable) {
            $invoice = $this->inMemoryInvoice(['id' => 5]);
            $invoice->checkout->status = $status;

            $html = $this->renderInvoicesTable(
                Collection::make([$invoice]),
                $editable
            );

            expect($html)->toContain($label)
                ->toContain($class);
            if (in_array($status, ['paid', 'verified'], true)) {
                expect($html)->not->toContain('Cancelada')->not->toContain('text-red-700');
            }
        }
    }
});

test('invoice controls use flux and server side livewire bindings', function (): void {
    foreach ([true, false] as $editable) {
        $html = Livewire::actingAs(User::factory()->create(['role' => 'financial']))
            ->test(InvoiceTable::class, ['billed' => ! $editable])->html();
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);
        $xpath = new DOMXPath($document);

        expect($xpath->evaluate('count(//*[@data-flux-input]//input[@type="search"])'))->toBe(1.0)
            ->and($xpath->evaluate('count(//select[@data-flux-select-native])'))->toBe(1.0);
        foreach (['25', '50', '100'] as $value) {
            expect($xpath->evaluate('count(//select/option[@value="'.$value.'"])'))->toBe(1.0);
        }
        expect($xpath->evaluate('count(//select/option[@value="all"])'))->toBe(0.0)
            ->and($html)->toContain('wire:model.live.debounce.300ms="search"')
            ->toContain('wire:model.live="perPage"')
            ->toContain('Buscar facturas')
            ->toContain('Filas por página');
    }
});

test('pending invoice table renders editar link and billed table does not', function (): void {
    $pending = $this->inMemoryInvoice([
        'id' => 5,
        'number' => null,
        'billed_at' => null,
    ]);

    $pendingHtml = $this->renderInvoicesTable(
        Collection::make([$pending]),
        true
    );

    expect($pendingHtml)->toContain('Editar')
        ->toContain('/invoices/5/edit')
        ->toContain('data-flux-table')->not->toContain('data-invoice-table');

    $billed = $this->inMemoryInvoice([
        'id' => 6,
        'number' => 'F2024-001',
        'billed_at' => now(),
    ]);

    // The index renders the billed table exactly like this: no editable column.
    $billedHtml = $this->renderInvoicesTable(
        Collection::make([$billed]),
        false
    );

    expect($billedHtml)->not->toContain('Editar')->not->toContain('/invoices/6/edit');
});

// ------------------------------------------------------------------
// Route/persistence contract (requires the tenant database)
// ------------------------------------------------------------------
test('guest cannot open or update invoice billing', function (): void {
    $this->requireTenantDatabase();

    $invoice = $this->createPendingInvoice();

    $this->get(route('invoices.edit', ['invoice' => $invoice]))
        ->assertRedirect(route('login'));

    $this->put(route('invoices.update', ['invoice' => $invoice]), $this->billingPayload())
        ->assertRedirect(route('login'));

    $this->assertAddressRow($invoice->address_id, $this->addressOriginalAttributes());
});

test('admin financial and superadmin can open the invoices area', function (): void {
    $this->requireTenantDatabase();

    foreach (['admin', 'financial', 'superadmin'] as $role) {
        $this->actingAsWebUser(User::factory()->create(['role' => $role]));

        $this->get(route('invoices.index'))->assertOk();
    }

    // A plain customer is logged out and redirected to login instead.
    $this->actingAsWebUser(User::factory()->create(['role' => 'customer']));

    $response = $this->get(route('invoices.index'));

    expect($response->isRedirect(route('login')))->toBeTrue()
        ->and(auth()->check())->toBeFalse();
});

test('edit form renders current billing values for a pending invoice', function (): void {
    $this->requireTenantDatabase();

    $invoice = $this->createPendingInvoice();
    $this->actingAsWebUser(User::factory()->create(['role' => 'superadmin']));

    $response = $this->get(route('invoices.edit', ['invoice' => $invoice]));

    $response->assertOk()
        ->assertSee('Editar datos de facturación')
        ->assertSee($this->addressOriginalAttributes()['name'])
        ->assertSee($this->addressOriginalAttributes()['tax_id'])
        ->assertSee($this->addressOriginalAttributes()['street']);

    // The form must target this invoice's update route URL, which needs
    // the bound {invoice} parameter.
    expect($response->getContent())->toContain('/invoices/'.$invoice->id);
    expect($response->getContent())->toContain(route('invoices.update', ['invoice' => $invoice]));
});

test('update writes the billing data on the same shared address', function (): void {
    $this->requireTenantDatabase();

    $user = User::factory()->create(['role' => 'customer']);
    $address = $this->createAddress($user);
    $checkout = $this->createCheckout($user, 100);
    $invoice = $this->createInvoice($checkout->id, $address->id);

    // A second checkout+invoice reuses the very same address row.
    $otherCheckout = $this->createCheckout($user, 50);
    $otherInvoice = $this->createInvoice($otherCheckout->id, $address->id);

    $this->actingAsWebUser(User::factory()->create(['role' => 'financial']));

    $response = $this->put(route('invoices.update', ['invoice' => $invoice]), $this->billingPayload());

    $response->assertRedirect(route('invoices.index'));

    $reloadedAddress = Address::query()->find($address->id);
    $reloadedInvoice = $invoice->fresh();
    $reloadedCheckout = $checkout->fresh();

    // The same address row was updated in place.
    expect($reloadedAddress->id)->toBe($address->id);
    expect($reloadedAddress->name)->toBe('Pagador Actualizado')
        ->and($reloadedAddress->tax_type)->toBe('NIF')
        ->and($reloadedAddress->tax_id)->toBe('87654321X')
        ->and($reloadedAddress->street)->toBe('Calle Nueva')
        ->and($reloadedAddress->getAttribute('street_number'))->toBe('22')
        ->and($reloadedAddress->zip)->toBe('28002')
        ->and($reloadedAddress->country)->toBe('ES')
        ->and($reloadedAddress->ofcont)->toBe('A1')
        ->and($reloadedAddress->gestor)->toBe('G1')
        ->and($reloadedAddress->untram)->toBe('U1');

    // The invoice keeps pointing at the same address and stays pending.
    expect($reloadedInvoice->address_id)->toBe($address->id);
    expect($reloadedInvoice->billed_at)->toBeNull()
        ->and($reloadedInvoice->number)->toBeNull()
        ->and($reloadedInvoice->to_bill)->toBeTrue();

    // The checkout is untouched.
    expect($reloadedCheckout->status)->toBe('paid');
    expect($reloadedCheckout->amount)->toEqual(100);

    // The invoice sharing the address sees the update.
    $otherFresh = $otherInvoice->fresh();
    expect($otherFresh->address_id)->toBe($address->id);
    $otherAddress = $otherFresh->address()->firstOrFail();
    expect($otherAddress->name)->toBe('Pagador Actualizado')
        ->and($otherAddress->tax_id)->toBe('87654321X');
});

test('invalid billing data returns errors and leaves the address unchanged', function (): void {
    $this->requireTenantDatabase();

    $user = User::factory()->create(['role' => 'customer']);
    $address = $this->createAddress($user);
    $invoice = $this->createInvoice($this->createCheckout($user, 100)->id, $address->id);

    $this->actingAsWebUser(User::factory()->create(['role' => 'admin']));

    $response = $this->put(route('invoices.update', ['invoice' => $invoice]), $this->billingPayload([
        'name' => '', // required
        'tax_id' => '12345678X', // invalid NIF control letter
    ]));

    $response->assertSessionHasErrors(['name', 'tax_id']);

    $this->assertAddressRow($address->id, $this->addressOriginalAttributes());
});

test('billed numbered not to bill and zero amount invoices cannot be edited or updated', function (): void {
    $this->requireTenantDatabase();

    $user = User::factory()->create(['role' => 'customer']);
    $address = $this->createAddress($user);
    $this->actingAsWebUser(User::factory()->create(['role' => 'admin']));

    $cases = [
        'billed' => ['billed_at' => now()],
        'numbered' => ['number' => 'F2024-001'],
        'not to bill' => ['to_bill' => false],
    ];

    foreach ($cases as $attributes) {
        $invoice = $this->createInvoice($this->createCheckout($user, 100)->id, $address->id, $attributes);

        $this->get(route('invoices.edit', ['invoice' => $invoice]))->assertNotFound();

        $this->put(route('invoices.update', ['invoice' => $invoice]), $this->billingPayload())->assertNotFound();
    }

    // A pending invoice whose checkout amount is zero is not editable either.
    $invoice = $this->createInvoice($this->createCheckout($user, 0)->id, $address->id);

    $this->get(route('invoices.edit', ['invoice' => $invoice]))->assertNotFound();
    $this->put(route('invoices.update', ['invoice' => $invoice]), $this->billingPayload())->assertNotFound();
});
