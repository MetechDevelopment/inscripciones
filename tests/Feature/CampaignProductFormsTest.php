<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Partner;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Validator;
use Tests\TestCase;

class CampaignProductFormsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Validator::fakeDnsLookups();
        $this->actingAsWebUser(User::factory()->create(['role' => 'admin']))
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test']);
    }

    protected function tearDown(): void
    {
        Validator::fakeDnsLookups(false);

        parent::tearDown();
    }

    public function test_campaign_can_be_created_with_complete_configuration_and_only_validated_fields(): void
    {
        $this->post(route('campaigns.store'), $this->campaignData() + [
            'image' => UploadedFile::fake()->image('banner.png'),
            'paid_code_counter' => 999,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $campaign = Campaign::query()->sole();
        $this->assertSame('Campaña de prueba', $campaign->name);
        $this->assertSame('smtp', $campaign->mailer);
        $this->assertSame('evento@example.com', $campaign->from_address);
        $this->assertSame('Condiciones del evento', $campaign->conditions);
        $this->assertNull($campaign->paid_code_counter);
        Storage::disk('public')->assertExists($campaign->image);
    }

    public function test_campaign_duplicate_form_precopies_configuration_without_writing_anything(): void
    {
        $source = $this->campaign();
        $this->product($source);
        Storage::disk('public')->put($source->image, 'original-image');
        $attributes = $source->getAttributes();

        $this->get(route('campaigns.create', ['duplicate' => $source->id]))
            ->assertOk()->assertSee('Duplicar Campaña')->assertSee('Guardar copia')
            ->assertSeeHtml('value="campanaprueba"')->assertSeeHtml('name="source_campaign_id"')
            ->assertSee('evento@example.com')->assertSee('Condiciones del evento')
            ->assertSee(asset('storage/'.$source->image));

        $this->assertSame(1, Campaign::query()->count());
        $this->assertSame(1, Product::query()->count());
        $this->assertSame([$source->image], Storage::disk('public')->allFiles());
        $this->get(route('campaigns.index'))->assertOk();
        $this->assertSame($attributes, $source->fresh()->getAttributes());
        $this->assertSame(1, Campaign::query()->count());
    }

    public function test_saving_campaign_copy_keeps_configuration_and_copies_image_but_not_products_or_counters(): void
    {
        $source = $this->campaign();
        $source->forceFill(['paid_code_counter' => 12])->save();
        $this->product($source);
        Storage::disk('public')->put($source->image, 'original-image');
        $attributes = $source->getAttributes();

        $this->post(route('campaigns.store'), array_replace($this->campaignData(), [
            'source_campaign_id' => $source->id,
            'name' => 'Nueva edición',
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $copy = Campaign::query()->whereKeyNot($source->id)->sole();
        $this->assertSame('Nueva edición', $copy->name);
        foreach (array_keys($this->campaignData()) as $field) {
            if ($field !== 'name') {
                $this->assertEquals($source->$field, $copy->$field, $field);
            }
        }
        $this->assertNotSame($source->image, $copy->image);
        $this->assertSame('original-image', Storage::disk('public')->get($copy->image));
        $this->assertSame(0, $copy->products()->count());
        $this->assertNull($copy->paid_code_counter);
        $this->assertSame($attributes, $source->fresh()->getAttributes());
        Storage::disk('public')->delete($copy->image);
        Storage::disk('public')->assertExists($source->image);
    }

    public function test_campaign_copy_can_replace_image_and_edit_folder_before_saving(): void
    {
        $source = $this->campaign();
        Storage::disk('public')->put($source->image, 'original-image');

        $this->post(route('campaigns.store'), array_replace($this->campaignData(), [
            'source_campaign_id' => $source->id,
            'folder' => 'otra-edicion',
            'image' => UploadedFile::fake()->image('replacement.jpg'),
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $copy = Campaign::query()->whereKeyNot($source->id)->sole();
        $this->assertSame('otra-edicion', $copy->folder);
        $this->assertNotSame($source->image, $copy->image);
        Storage::disk('public')->assertExists($copy->image);
        $this->assertSame('original-image', Storage::disk('public')->get($source->image));
    }

    public function test_invalid_campaign_copy_preserves_input_and_does_not_create_records_or_files(): void
    {
        $source = $this->campaign();
        Storage::disk('public')->put($source->image, 'original-image');
        $url = route('campaigns.create', ['duplicate' => $source->id]);

        $this->from($url)->post(route('campaigns.store'), array_replace($this->campaignData(), [
            'source_campaign_id' => $source->id,
            'name' => 'Nombre editado',
            'folder' => '../no-permitida',
        ]))->assertRedirect($url)->assertSessionHasErrors('folder');

        $this->get($url)->assertOk()->assertSeeHtml('value="Nombre editado"')
            ->assertSeeHtml('value="../no-permitida"')->assertSee('La carpeta solo puede contener');
        $this->assertSame(1, Campaign::query()->count());
        $this->assertSame([$source->image], Storage::disk('public')->allFiles());
    }

    public function test_campaign_update_saves_all_configuration_and_preserves_image(): void
    {
        $campaign = $this->campaign();
        Storage::disk('public')->put($campaign->image, 'original-image');

        $this->put(route('campaigns.update', $campaign), array_replace($this->campaignData(), [
            'name' => 'Nombre actualizado',
            'folder' => 'nueva-carpeta',
            'from_name' => 'Nuevo remitente',
            'conditions' => 'Nuevas condiciones',
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $campaign->refresh();
        $this->assertSame('nueva-carpeta', $campaign->folder);
        $this->assertSame('Nuevo remitente', $campaign->from_name);
        $this->assertSame('Nuevas condiciones', $campaign->conditions);
        $this->assertSame('campaigns/source.png', $campaign->image);
        Storage::disk('public')->assertExists($campaign->image);
    }

    public function test_new_campaign_requires_an_image_and_rejects_invalid_relations_and_configuration(): void
    {
        $this->post(route('campaigns.store'), array_replace($this->campaignData(), [
            'partner_id' => 999999,
            'mailer' => 'not-configured',
            'from_address' => 'invalid',
        ]))->assertSessionHasErrors(['image', 'partner_id', 'mailer', 'from_address']);
        $this->assertSame(0, Campaign::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_campaign_upload_rejects_non_images_and_oversized_files_without_writes(): void
    {
        foreach ([UploadedFile::fake()->create('document.pdf', 20, 'application/pdf'), UploadedFile::fake()->image('big.png')->size(1001)] as $image) {
            $this->post(route('campaigns.store'), $this->campaignData() + ['image' => $image])
                ->assertSessionHasErrors('image');
        }
        $this->assertSame(0, Campaign::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_product_duplicate_form_precopies_all_editable_fields_without_creating_a_record(): void
    {
        $product = $this->product($this->campaign());
        $attributes = $product->getAttributes();

        $this->get(route('products.create', ['duplicate' => $product->id]))
            ->assertOk()->assertSee('Duplicar Producto')->assertSee('Guardar copia')
            ->assertSeeHtml('value="SKU-001"')->assertSeeHtml('value="2027-01-15T09:30"')
            ->assertSeeHtml('name="first_action"')->assertSeeHtml('name="max_quantity"')
            ->assertSee('Descripción de prueba')->assertSeeHtml('value="3"')
            ->assertSeeHtml('value="https://example.com"');

        $this->get(route('products.index'))->assertOk();
        $this->assertSame(1, Product::query()->count());
        $this->assertSame($attributes, $product->fresh()->getAttributes());
    }

    public function test_product_copy_can_keep_external_identifier_and_choose_another_campaign(): void
    {
        $campaign = $this->campaign();
        $source = $this->product($campaign);
        $destination = $this->campaign(['name' => 'Campaña destino']);
        $attributes = $source->getAttributes();

        $this->post(route('products.store'), array_replace($this->productData($campaign), [
            'name' => 'Nueva edición del producto',
            'campaign_id' => $destination->id,
            'first_action' => 'pay',
            'max_quantity' => 8,
            'id' => $source->id,
            'status' => 'inactive',
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $copy = Product::query()->whereKeyNot($source->id)->sole();
        $this->assertSame('SKU-001', $copy->product_id);
        $this->assertSame('Nueva edición del producto', $copy->name);
        $this->assertSame($destination->id, $copy->campaign_id);
        $this->assertSame('pay', $copy->first_action);
        $this->assertEquals(8, $copy->max_quantity);
        $this->assertSame('inactive', $copy->status);
        $this->assertSame(0, $copy->registrations()->count());
        $this->assertSame(0, $copy->discounts()->count());
        $this->assertSame($attributes, $source->fresh()->getAttributes());
    }

    public function test_product_identifier_can_be_changed_before_saving_a_copy(): void
    {
        $campaign = $this->campaign();
        $source = $this->product($campaign);
        $this->post(route('products.store'), array_replace($this->productData($campaign), ['product_id' => 'SKU-NEW']))
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('SKU-NEW', Product::query()->whereKeyNot($source->id)->sole()->product_id);
        $this->assertSame('SKU-001', $source->fresh()->product_id);
    }

    public function test_product_update_validates_and_saves_registration_settings_but_does_not_change_identifier(): void
    {
        $campaign = $this->campaign();
        $product = $this->product($campaign);
        $this->get(route('products.edit', $product))->assertOk()
            ->assertSee('Acción inicial')->assertSee('Cantidad máxima')->assertSee('Duplicar');
        $this->put(route('products.update', $product), array_replace($this->productData($campaign), [
            'first_action' => 'pay',
            'max_quantity' => 5,
            'product_id' => 'TAMPERED',
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $product->refresh();
        $this->assertSame('SKU-001', $product->product_id);
        $this->assertSame('pay', $product->first_action);
        $this->assertEquals(5, $product->max_quantity);

        $this->put(route('products.update', $product), array_replace($this->productData($campaign), [
            'first_action' => '',
            'max_quantity' => '',
        ]))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertNull($product->fresh()->first_action);
        $this->assertEquals(0, $product->fresh()->max_quantity);
    }

    public function test_api_registration_status_can_be_created_disabled_and_toggled_in_admin(): void
    {
        $campaign = $this->campaign();
        $this->post(route('products.store'), $this->productData($campaign) + ['status' => 'inactive'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $product = Product::query()->sole();
        $this->assertSame('inactive', $product->status);
        $this->get(route('products.edit', $product))->assertOk()->assertSee('Inscripciones API')->assertSee('Desactivar solo impide');
        $this->get(route('products.show', $product))->assertOk()->assertSee('Inscripciones API desactivadas');
        $this->get(route('products.index'))->assertOk()->assertSee('Inscripciones API desactivadas');

        foreach (['active', 'inactive'] as $status) {
            $this->put(route('products.update', $product), $this->productData($campaign) + ['status' => $status])
                ->assertSessionHasNoErrors()->assertRedirect();
            $this->assertSame($status, $product->fresh()->status);
        }

        $this->put(route('products.update', $product), $this->productData($campaign) + ['status' => 'invalid'])
            ->assertSessionHasErrors('status');
        $this->assertSame('inactive', $product->fresh()->status);
    }

    public function test_invalid_product_settings_are_rejected_on_creation_and_update_without_modifying_source(): void
    {
        $campaign = $this->campaign();
        $product = $this->product($campaign);
        $attributes = $product->getAttributes();
        $invalid = array_replace($this->productData($campaign), [
            'product_id' => '',
            'campaign_id' => 999999,
            'end_date' => '2027-01-14T09:30',
            'first_action' => 'invalid',
            'max_quantity' => -1,
            'url' => 'not-a-url',
        ]);
        $this->post(route('products.store'), $invalid)
            ->assertSessionHasErrors(['product_id', 'campaign_id', 'end_date', 'first_action', 'max_quantity', 'url']);
        $this->put(route('products.update', $product), $invalid)
            ->assertSessionHasErrors(['campaign_id', 'end_date', 'first_action', 'max_quantity', 'url']);
        $this->assertSame(1, Product::query()->count());
        $this->assertSame($attributes, $product->fresh()->getAttributes());
    }

    public function test_product_validation_failure_keeps_edited_copy_values(): void
    {
        $campaign = $this->campaign();
        $product = $this->product($campaign);
        $url = route('products.create', ['duplicate' => $product->id]);
        $this->from($url)->post(route('products.store'), array_replace($this->productData($campaign), [
            'name' => 'Nombre editado',
            'max_quantity' => -1,
        ]))->assertRedirect($url)->assertSessionHasErrors('max_quantity');
        $this->get($url)->assertOk()->assertSeeHtml('value="Nombre editado"')->assertSeeHtml('value="-1"');
        $this->assertSame(1, Product::query()->count());
    }

    public function test_optional_product_values_allow_free_unlimited_online_products_on_create_and_update(): void
    {
        $campaign = $this->campaign();
        $data = array_replace($this->productData($campaign), [
            'price' => '',
            'max_quantity' => '',
            'first_action' => '',
            'description' => '',
            'place' => '',
            'mode' => 'online',
        ]);

        $this->post(route('products.store'), $data)->assertSessionHasNoErrors()->assertRedirect();
        $product = Product::query()->sole();
        $this->assertEquals(0, $product->price);
        $this->assertEquals(0, $product->max_quantity);
        $this->assertNull($product->first_action);
        $this->assertNull($product->place);

        $product->update(['price' => 50, 'max_quantity' => 5, 'first_action' => 'pay']);
        $this->put(route('products.update', $product), $data)->assertSessionHasNoErrors()->assertRedirect();
        $product->refresh();
        $this->assertEquals(0, $product->price);
        $this->assertEquals(0, $product->max_quantity);
        $this->assertNull($product->first_action);
    }

    public function test_campaign_copy_with_missing_original_image_does_not_create_a_record(): void
    {
        $source = $this->campaign();
        $this->post(route('campaigns.store'), $this->campaignData() + ['source_campaign_id' => $source->id])
            ->assertSessionHasErrors('image');
        $this->assertSame(1, Campaign::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame('campaigns/source.png', $source->fresh()->image);
    }

    public function test_unavailable_duplicate_sources_are_not_accepted(): void
    {
        $this->get(route('campaigns.create', ['duplicate' => 999999]))->assertNotFound();
        $this->get(route('products.create', ['duplicate' => 999999]))->assertNotFound();
        $this->post(route('campaigns.store'), $this->campaignData() + ['source_campaign_id' => 999999])
            ->assertSessionHasErrors('source_campaign_id');
        $this->assertSame(0, Campaign::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_duplicate_sources_and_relations_from_another_tenant_database_are_not_available(): void
    {
        config(['database.connections.other_tenant' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]]);

        try {
            foreach (['campaigns', 'products', 'partners'] as $table) {
                Schema::connection('other_tenant')->create($table, function (Blueprint $table): void {
                    $table->id();
                    $table->string('name');
                });
                DB::connection('other_tenant')->table($table)->insert(['id' => 900001, 'name' => 'Otro tenant']);
            }

            $this->get(route('campaigns.create', ['duplicate' => 900001]))->assertNotFound();
            $this->get(route('products.create', ['duplicate' => 900001]))->assertNotFound();
            $this->post(route('campaigns.store'), $this->campaignData() + ['source_campaign_id' => 900001])
                ->assertSessionHasErrors('source_campaign_id');
            $this->post(route('campaigns.store'), array_replace($this->campaignData(), [
                'partner_id' => 900001,
                'image' => UploadedFile::fake()->image('banner.png'),
            ]))->assertSessionHasErrors('partner_id');
            $campaign = $this->campaign();
            $this->post(route('products.store'), array_replace($this->productData($campaign), ['campaign_id' => 900001]))
                ->assertSessionHasErrors('campaign_id');

            $this->assertSame(1, Campaign::query()->count());
            $this->assertSame(0, Product::query()->count());
            $this->assertSame([], Storage::disk('public')->allFiles());
            foreach (['campaigns', 'products', 'partners'] as $table) {
                $this->assertSame(1, DB::connection('other_tenant')->table($table)->count());
            }
        } finally {
            DB::purge('other_tenant');
        }
    }

    public function test_customer_cannot_open_or_save_copies(): void
    {
        $campaign = $this->campaign();
        $product = $this->product($campaign);
        $customer = User::factory()->create(['role' => 'customer']);
        foreach ([route('campaigns.create', ['duplicate' => $campaign->id]), route('products.create', ['duplicate' => $product->id])] as $url) {
            $this->actingAsWebUser($customer)->get($url)->assertRedirect(route('login'));
        }
        $this->actingAsWebUser($customer)->post(route('campaigns.store'), $this->campaignData() + ['source_campaign_id' => $campaign->id])
            ->assertRedirect(route('login'));
        $this->actingAsWebUser($customer)->post(route('products.store'), $this->productData($campaign))
            ->assertRedirect(route('login'));
        $this->assertSame(1, Campaign::query()->count());
        $this->assertSame(1, Product::query()->count());
    }

    /** @return array<string, mixed> */
    private function campaignData(): array
    {
        return [
            'name' => 'Campaña de prueba',
            'folder' => 'campanaprueba',
            'partner_id' => Partner::query()->where('slug', 'expansion')->sole()->id,
            'mailer' => 'smtp',
            'from_address' => 'evento@example.com',
            'from_name' => 'Eventos',
            'url' => 'https://example.com',
            'short_name' => 'PRUEBA',
            'conditions' => 'Condiciones del evento',
            'legal' => 'Texto legal del evento',
        ];
    }

    /** @param array<string, mixed> $overrides */
    private function campaign(array $overrides = []): Campaign
    {
        return Campaign::query()->create(array_replace($this->campaignData() + ['image' => 'campaigns/source.png'], $overrides))->fresh();
    }

    /** @return array<string, mixed> */
    private function productData(Campaign $campaign): array
    {
        return [
            'product_id' => 'SKU-001',
            'name' => 'Producto de prueba',
            'url' => 'https://example.com',
            'description' => 'Descripción de prueba',
            'price' => '125.50',
            'mode' => 'presencial',
            'place' => 'Madrid',
            'start_date' => '2027-01-15T09:30',
            'end_date' => '2027-01-16T18:00',
            'campaign_id' => $campaign->id,
            'first_action' => 'accept',
            'max_quantity' => 3,
        ];
    }

    private function product(Campaign $campaign): Product
    {
        return Product::query()->create($this->productData($campaign))->fresh();
    }
}
