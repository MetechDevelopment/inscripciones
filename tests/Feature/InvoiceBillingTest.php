<?php

namespace Tests\Feature;

use App\Http\Middleware\Admin;
use App\Http\Requests\UpdateInvoiceBillingRequest;
use App\Livewire\Invoices\Table as InvoiceTable;
use App\Models\Address;
use App\Models\Checkout;
use App\Models\Invoice;
use App\Models\User;
use App\View\Components\Invoices\Table;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Spatie\Multitenancy\Models\Tenant;
use Tests\TestCase;
use Throwable;

/**
 * Feature tests for the invoice billing edit contract (T3).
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
class InvoiceBillingTest extends TestCase
{
    use RefreshDatabase;

    private int $testProductId = 1;

    // ------------------------------------------------------------------
    // Validation contract (no database required)
    // ------------------------------------------------------------------

    public function test_update_invoice_billing_accepts_valid_payloads_for_every_tax_type(): void
    {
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
    }

    public function test_update_invoice_billing_rejects_missing_required_billing_fields(): void
    {
        $validator = $this->validatorWithRequestRules([]);

        $this->assertTrue($validator->fails());

        foreach (['name', 'tax_type', 'tax_id', 'street', 'street_number', 'zip', 'city', 'country', 'state'] as $field) {
            $this->assertTrue(
                $validator->errors()->has($field),
                sprintf('Expected a validation error for missing required field [%s].', $field)
            );
        }
    }

    public function test_update_invoice_billing_rejects_invalid_tax_and_required_data(): void
    {
        $validator = $this->validatorWithRequestRules($this->billingPayload([
            'name' => null, // required
            'tax_id' => '12345678X', // wrong NIF control letter
        ]));

        $this->assertTrue($validator->fails());
        $this->assertTrue($validator->errors()->has('name'), 'Expected an error for the missing payer name.');
        $this->assertTrue($validator->errors()->has('tax_id'), 'Expected an error for the invalid NIF letter.');

        $validator = $this->validatorWithRequestRules($this->billingPayload([
            'tax_type' => 'Licencia', // not in the allowed tax types
        ]));

        $this->assertTrue($validator->fails());
        $this->assertTrue($validator->errors()->has('tax_type'), 'Expected an error for an unknown tax type.');

        $validator = $this->validatorWithRequestRules($this->billingPayload([
            'country' => 'ESP', // country must be at most 2 characters
        ]));

        $this->assertTrue($validator->fails());
        $this->assertTrue($validator->errors()->has('country'), 'Expected an error for an oversized country code.');
    }

    // ------------------------------------------------------------------
    // Admin gate (no database required)
    // ------------------------------------------------------------------

    public function test_admin_middleware_allows_admin_financial_and_superadmin_roles(): void
    {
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
    }

    public function test_admin_middleware_redirects_other_roles_to_login(): void
    {
        $this->actingAs(new User(['role' => 'customer']));

        $response = (new Admin)->handle(Request::create('/invoices'), function (): Response {
            return new Response('passed-through');
        });

        $this->assertTrue($response->isRedirect(route('login')));
        $this->assertFalse(auth()->check(), 'Expected the non-admin user to be logged out.');
    }

    // ------------------------------------------------------------------
    // Pending/billed table contract (no database required)
    // ------------------------------------------------------------------

    public function test_invoice_table_displays_verified_purchases_as_paid(): void
    {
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

                $this->assertStringContainsString($label, $html);
                $this->assertStringContainsString($class, $html);
                if (in_array($status, ['paid', 'verified'], true)) {
                    $this->assertStringNotContainsString('Cancelada', $html);
                    $this->assertStringNotContainsString('text-red-700', $html);
                }
            }
        }
    }

    public function test_invoice_controls_use_flux_and_server_side_livewire_bindings(): void
    {
        foreach ([true, false] as $editable) {
            $html = Livewire::actingAs(User::factory()->create(['role' => 'financial']))
                ->test(InvoiceTable::class, ['billed' => ! $editable])->html();
            $document = new DOMDocument;
            @$document->loadHTML('<?xml encoding="UTF-8">'.$html);
            $xpath = new DOMXPath($document);

            $this->assertSame(1, $xpath->query('//*[@data-flux-input]//input[@type="search"]')->length);
            $this->assertSame(1, $xpath->query('//select[@data-flux-select-native]')->length);
            foreach (['25', '50', '100'] as $value) {
                $this->assertSame(1, $xpath->query('//select/option[@value="'.$value.'"]')->length);
            }
            $this->assertSame(0, $xpath->query('//select/option[@value="all"]')->length);
            $this->assertStringContainsString('wire:model.live.debounce.300ms="search"', $html);
            $this->assertStringContainsString('wire:model.live="perPage"', $html);
            $this->assertStringContainsString('Buscar facturas', $html);
            $this->assertStringContainsString('Filas por página', $html);
        }
    }

    public function test_pending_invoice_table_renders_editar_link_and_billed_table_does_not(): void
    {
        $pending = $this->inMemoryInvoice([
            'id' => 5,
            'number' => null,
            'billed_at' => null,
        ]);

        $pendingHtml = $this->renderInvoicesTable(
            Collection::make([$pending]),
            true
        );

        $this->assertStringContainsString('Editar', $pendingHtml);
        $this->assertStringContainsString('/invoices/5/edit', $pendingHtml);
        $this->assertStringContainsString('data-flux-table', $pendingHtml);
        $this->assertStringNotContainsString('data-invoice-table', $pendingHtml);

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

        $this->assertStringNotContainsString('Editar', $billedHtml);
        $this->assertStringNotContainsString('/invoices/6/edit', $billedHtml);
    }

    // ------------------------------------------------------------------
    // Route/persistence contract (requires the tenant database)
    // ------------------------------------------------------------------

    public function test_guest_cannot_open_or_update_invoice_billing(): void
    {
        $this->requireTenantDatabase();

        $invoice = $this->createPendingInvoice();

        $this->get(route('invoices.edit', ['invoice' => $invoice]))
            ->assertRedirect(route('login'));

        $this->put(route('invoices.update', ['invoice' => $invoice]), $this->billingPayload())
            ->assertRedirect(route('login'));

        $this->assertAddressRow($invoice->address_id, $this->addressOriginalAttributes());
    }

    public function test_admin_financial_and_superadmin_can_open_the_invoices_area(): void
    {
        $this->requireTenantDatabase();

        foreach (['admin', 'financial', 'superadmin'] as $role) {
            $this->actingAsWebUser(User::factory()->create(['role' => $role]));

            $this->get(route('invoices.index'))->assertOk();
        }

        // A plain customer is logged out and redirected to login instead.
        $this->actingAsWebUser(User::factory()->create(['role' => 'customer']));

        $response = $this->get(route('invoices.index'));

        $this->assertTrue($response->isRedirect(route('login')));
        $this->assertFalse(auth()->check());
    }

    public function test_edit_form_renders_current_billing_values_for_a_pending_invoice(): void
    {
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
        $this->assertStringContainsString(
            '/invoices/'.$invoice->id,
            $response->getContent()
        );
        $this->assertStringContainsString(
            route('invoices.update', ['invoice' => $invoice]),
            $response->getContent()
        );
    }

    public function test_update_writes_the_billing_data_on_the_same_shared_address(): void
    {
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
        $this->assertSame($address->id, $reloadedAddress->id);
        $this->assertSame('Pagador Actualizado', $reloadedAddress->name);
        $this->assertSame('NIF', $reloadedAddress->tax_type);
        $this->assertSame('87654321X', $reloadedAddress->tax_id);
        $this->assertSame('Calle Nueva', $reloadedAddress->street);
        $this->assertSame('22', $reloadedAddress->getAttribute('street_number'));
        $this->assertSame('28002', $reloadedAddress->zip);
        $this->assertSame('ES', $reloadedAddress->country);
        $this->assertSame('A1', $reloadedAddress->ofcont);
        $this->assertSame('G1', $reloadedAddress->gestor);
        $this->assertSame('U1', $reloadedAddress->untram);

        // The invoice keeps pointing at the same address and stays pending.
        $this->assertSame($address->id, $reloadedInvoice->address_id);
        $this->assertNull($reloadedInvoice->billed_at);
        $this->assertNull($reloadedInvoice->number);
        $this->assertTrue($reloadedInvoice->to_bill);

        // The checkout is untouched.
        $this->assertSame('paid', $reloadedCheckout->status);
        $this->assertEquals(100, $reloadedCheckout->amount);

        // The invoice sharing the address sees the update.
        $otherFresh = $otherInvoice->fresh();
        $this->assertSame($address->id, $otherFresh->address_id);
        $otherAddress = $otherFresh->address()->firstOrFail();
        $this->assertSame('Pagador Actualizado', $otherAddress->name);
        $this->assertSame('87654321X', $otherAddress->tax_id);
    }

    public function test_invalid_billing_data_returns_errors_and_leaves_the_address_unchanged(): void
    {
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
    }

    public function test_billed_numbered_not_to_bill_and_zero_amount_invoices_cannot_be_edited_or_updated(): void
    {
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
    }

    // ------------------------------------------------------------------
    // Fixtures and helpers
    // ------------------------------------------------------------------

    /**
     * Confirm that the isolated MySQL tenant created by the test bootstrap is ready.
     * RefreshDatabase owns migration and transaction cleanup for this class.
     */
    private function requireTenantDatabase(): void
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

    private function createAddress(User $user): Address
    {
        return Address::query()->forceCreate(array_merge($this->addressOriginalAttributes(), [
            'user_id' => $user->id,
        ]));
    }

    private function addressOriginalAttributes(): array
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

    private function assertAddressRow(int $addressId, array $attributes): void
    {
        $address = Address::query()->find($addressId);

        $this->assertNotNull($address, 'Expected the fixture address row to exist.');
        $this->assertSame($attributes['name'], $address->name);
        $this->assertSame($attributes['tax_type'], $address->tax_type);
        $this->assertSame($attributes['tax_id'], $address->tax_id);
        $this->assertSame($attributes['street'], $address->street);
        $this->assertSame($attributes['street_number'], $address->getAttribute('street_number'));
        $this->assertSame($attributes['zip'], $address->zip);
        $this->assertSame($attributes['city'], $address->city);
        $this->assertSame($attributes['state'], $address->state);
        $this->assertSame($attributes['country'], $address->country);
    }

    private function createPendingInvoice(): Invoice
    {
        $user = User::factory()->create(['role' => 'customer']);
        $address = $this->createAddress($user);
        $checkout = $this->createCheckout($user, 100);

        return $this->createInvoice($checkout->id, $address->id);
    }

    private function createCheckout(User $user, float $amount): Checkout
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

    private function createInvoice(int $checkoutId, int $addressId, array $attributes = []): Invoice
    {
        return Invoice::query()->forceCreate(array_merge([
            'checkout_id' => $checkoutId,
            'address_id' => $addressId,
            'to_bill' => true,
        ], $attributes));
    }

    private function billingPayload(array $overrides = []): array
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

    private function validatorWithRequestRules(array $data): \Illuminate\Contracts\Validation\Validator
    {
        $request = new UpdateInvoiceBillingRequest;
        $request->merge($data);

        return Validator::make($data, $request->rules());
    }

    private function errorsFor(\Illuminate\Contracts\Validation\Validator $validator): string
    {
        return implode('; ', $validator->errors()->all());
    }

    /**
     * Render the invoices table component exactly as the index does, so the
     * public component data (toggle, editable) resolution is exercised.
     */
    private function renderInvoicesTable($invoices, bool $editable): string
    {
        $component = new Table($invoices, $editable);

        return $component->resolveView()->with([
            'invoices' => $invoices,
            'editable' => $editable,
        ])->render();
    }

    /**
     * Build an in-memory invoice graph ready for table rendering without
     * touching the database. Non-fillable attributes (id, number,
     * billed_at) are applied with setAttribute so Eloquent accessors and
     * Blade can see them.
     */
    private function inMemoryInvoice(array $attributes = []): Invoice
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
