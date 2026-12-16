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

abstract class CampaignProductFormsTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    protected function campaignData(): array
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
    protected function campaign(array $overrides = []): Campaign
    {
        return Campaign::query()->create(array_replace($this->campaignData() + ['image' => 'campaigns/source.png'], $overrides))->fresh();
    }

    /** @return array<string, mixed> */
    protected function productData(Campaign $campaign): array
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

    protected function product(Campaign $campaign): Product
    {
        return Product::query()->create($this->productData($campaign))->fresh();
    }
}

pest()->extend(CampaignProductFormsTest::class);

beforeEach(function (): void {

    Storage::fake('public');
    Validator::fakeDnsLookups();
    $this->actingAsWebUser(User::factory()->create(['role' => 'admin']))
        ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test']);
});

afterEach(function (): void {
    Validator::fakeDnsLookups(false);
});

test('campaign can be created with complete configuration and only validated fields', function (): void {
    $this->post(route('campaigns.store'), $this->campaignData() + [
        'image' => UploadedFile::fake()->image('banner.png'),
        'paid_code_counter' => 999,
    ])->assertSessionHasNoErrors()->assertRedirect();

    $campaign = Campaign::query()->sole();
    expect($campaign->name)->toBe('Campaña de prueba')
        ->and($campaign->mailer)->toBe('smtp')
        ->and($campaign->from_address)->toBe('evento@example.com')
        ->and($campaign->conditions)->toBe('Condiciones del evento')
        ->and($campaign->paid_code_counter)->toBeNull();
    Storage::disk('public')->assertExists($campaign->image);
});

test('campaign duplicate form precopies configuration without writing anything', function (): void {
    $source = $this->campaign();
    $this->product($source);
    Storage::disk('public')->put($source->image, 'original-image');
    $attributes = $source->getAttributes();

    $this->get(route('campaigns.create', ['duplicate' => $source->id]))
        ->assertOk()->assertSee('Duplicar Campaña')->assertSee('Guardar copia')
        ->assertSeeHtml('value="campanaprueba"')->assertSeeHtml('name="source_campaign_id"')
        ->assertSee('evento@example.com')->assertSee('Condiciones del evento')
        ->assertSee(asset('storage/'.$source->image));

    expect(Campaign::query()->count())->toBe(1)
        ->and(Product::query()->count())->toBe(1)
        ->and(Storage::disk('public')->allFiles())->toBe([$source->image]);
    $this->get(route('campaigns.index'))->assertOk();
    expect($source->fresh()->getAttributes())->toBe($attributes)
        ->and(Campaign::query()->count())->toBe(1);
});

test('saving campaign copy keeps configuration and copies image but not products or counters', function (): void {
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
    expect($copy->name)->toBe('Nueva edición');
    foreach (array_keys($this->campaignData()) as $field) {
        if ($field !== 'name') {
            $this->assertEquals($source->getAttribute($field), $copy->getAttribute($field), $field);
        }
    }
    expect($copy->image)->not->toBe($source->image)
        ->and(Storage::disk('public')->get($copy->image))->toBe('original-image')
        ->and($copy->products()->count())->toBe(0)
        ->and($copy->paid_code_counter)->toBeNull()
        ->and($source->fresh()->getAttributes())->toBe($attributes);
    Storage::disk('public')->delete($copy->image);
    Storage::disk('public')->assertExists($source->image);
});

test('campaign copy can replace image and edit folder before saving', function (): void {
    $source = $this->campaign();
    Storage::disk('public')->put($source->image, 'original-image');

    $this->post(route('campaigns.store'), array_replace($this->campaignData(), [
        'source_campaign_id' => $source->id,
        'folder' => 'otra-edicion',
        'image' => UploadedFile::fake()->image('replacement.jpg'),
    ]))->assertSessionHasNoErrors()->assertRedirect();

    $copy = Campaign::query()->whereKeyNot($source->id)->sole();
    expect($copy->folder)->toBe('otra-edicion')
        ->and($copy->image)->not->toBe($source->image);
    Storage::disk('public')->assertExists($copy->image);
    expect(Storage::disk('public')->get($source->image))->toBe('original-image');
});

test('invalid campaign copy preserves input and does not create records or files', function (): void {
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
    expect(Campaign::query()->count())->toBe(1)
        ->and(Storage::disk('public')->allFiles())->toBe([$source->image]);
});

test('campaign update saves all configuration and preserves image', function (): void {
    $campaign = $this->campaign();
    Storage::disk('public')->put($campaign->image, 'original-image');

    $this->put(route('campaigns.update', $campaign), array_replace($this->campaignData(), [
        'name' => 'Nombre actualizado',
        'folder' => 'nueva-carpeta',
        'from_name' => 'Nuevo remitente',
        'conditions' => 'Nuevas condiciones',
    ]))->assertSessionHasNoErrors()->assertRedirect();

    $campaign->refresh();
    expect($campaign->folder)->toBe('nueva-carpeta')
        ->and($campaign->from_name)->toBe('Nuevo remitente')
        ->and($campaign->conditions)->toBe('Nuevas condiciones')
        ->and($campaign->image)->toBe('campaigns/source.png');
    Storage::disk('public')->assertExists($campaign->image);
});

test('new campaign requires an image and rejects invalid relations and configuration', function (): void {
    $this->post(route('campaigns.store'), array_replace($this->campaignData(), [
        'partner_id' => 999999,
        'mailer' => 'not-configured',
        'from_address' => 'invalid',
    ]))->assertSessionHasErrors(['image', 'partner_id', 'mailer', 'from_address']);
    expect(Campaign::query()->count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBeEmpty();
});

test('campaign upload rejects non images and oversized files without writes', function (): void {
    foreach ([UploadedFile::fake()->create('document.pdf', 20, 'application/pdf'), UploadedFile::fake()->image('big.png')->size(1001)] as $image) {
        $this->post(route('campaigns.store'), $this->campaignData() + ['image' => $image])
            ->assertSessionHasErrors('image');
    }
    expect(Campaign::query()->count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBeEmpty();
});

test('product duplicate form precopies all editable fields without creating a record', function (): void {
    $product = $this->product($this->campaign());
    $attributes = $product->getAttributes();

    $this->get(route('products.create', ['duplicate' => $product->id]))
        ->assertOk()->assertSee('Duplicar Producto')->assertSee('Guardar copia')
        ->assertSeeHtml('value="SKU-001"')->assertSeeHtml('value="2027-01-15T09:30"')
        ->assertSeeHtml('name="first_action"')->assertSeeHtml('name="max_quantity"')
        ->assertSee('Descripción de prueba')->assertSeeHtml('value="3"')
        ->assertSeeHtml('value="https://example.com"');

    $this->get(route('products.index'))->assertOk();
    expect(Product::query()->count())->toBe(1)
        ->and($product->fresh()->getAttributes())->toBe($attributes);
});

test('product copy can keep external identifier and choose another campaign', function (): void {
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
    expect($copy->product_id)->toBe('SKU-001')
        ->and($copy->name)->toBe('Nueva edición del producto')
        ->and($copy->campaign_id)->toBe($destination->id)
        ->and($copy->first_action)->toBe('pay')
        ->and($copy->max_quantity)->toEqual(8)
        ->and($copy->status)->toBe('inactive')
        ->and($copy->registrations()->count())->toBe(0)
        ->and($copy->discounts()->count())->toBe(0)
        ->and($source->fresh()->getAttributes())->toBe($attributes);
});

test('product identifier can be changed before saving a copy', function (): void {
    $campaign = $this->campaign();
    $source = $this->product($campaign);
    $this->post(route('products.store'), array_replace($this->productData($campaign), ['product_id' => 'SKU-NEW']))
        ->assertSessionHasNoErrors()->assertRedirect();
    expect(Product::query()->whereKeyNot($source->id)->sole()->product_id)->toBe('SKU-NEW')
        ->and($source->fresh()->product_id)->toBe('SKU-001');
});

test('product update validates and saves registration settings but does not change identifier', function (): void {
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
    expect($product->product_id)->toBe('SKU-001')
        ->and($product->first_action)->toBe('pay')
        ->and($product->max_quantity)->toEqual(5);

    $this->put(route('products.update', $product), array_replace($this->productData($campaign), [
        'first_action' => '',
        'max_quantity' => '',
    ]))->assertSessionHasNoErrors()->assertRedirect();
    expect($product->fresh()->first_action)->toBeNull()
        ->and($product->fresh()->max_quantity)->toEqual(0);
});

test('api registration status can be created disabled and toggled in admin', function (): void {
    $campaign = $this->campaign();
    $this->post(route('products.store'), $this->productData($campaign) + ['status' => 'inactive'])
        ->assertSessionHasNoErrors()->assertRedirect();
    $product = Product::query()->sole();
    expect($product->status)->toBe('inactive');
    $this->get(route('products.edit', $product))->assertOk()->assertSee('Inscripciones API')->assertSee('Desactivar solo impide');
    $this->get(route('products.show', $product))->assertOk()->assertSee('Inscripciones API desactivadas');
    $this->get(route('products.index'))->assertOk()->assertSee('Inscripciones API desactivadas');

    foreach (['active', 'inactive'] as $status) {
        $this->put(route('products.update', $product), $this->productData($campaign) + ['status' => $status])
            ->assertSessionHasNoErrors()->assertRedirect();
        expect($product->fresh()->status)->toBe($status);
    }

    $this->put(route('products.update', $product), $this->productData($campaign) + ['status' => 'invalid'])
        ->assertSessionHasErrors('status');
    expect($product->fresh()->status)->toBe('inactive');
});

test('invalid product settings are rejected on creation and update without modifying source', function (): void {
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
    expect(Product::query()->count())->toBe(1)
        ->and($product->fresh()->getAttributes())->toBe($attributes);
});

test('product validation failure keeps edited copy values', function (): void {
    $campaign = $this->campaign();
    $product = $this->product($campaign);
    $url = route('products.create', ['duplicate' => $product->id]);
    $this->from($url)->post(route('products.store'), array_replace($this->productData($campaign), [
        'name' => 'Nombre editado',
        'max_quantity' => -1,
    ]))->assertRedirect($url)->assertSessionHasErrors('max_quantity');
    $this->get($url)->assertOk()->assertSeeHtml('value="Nombre editado"')->assertSeeHtml('value="-1"');
    expect(Product::query()->count())->toBe(1);
});

test('optional product values allow free unlimited online products on create and update', function (): void {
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
    expect($product->price)->toEqual(0)
        ->and($product->max_quantity)->toEqual(0)
        ->and($product->first_action)->toBeNull()
        ->and($product->place)->toBeNull();

    $product->update(['price' => 50, 'max_quantity' => 5, 'first_action' => 'pay']);
    $this->put(route('products.update', $product), $data)->assertSessionHasNoErrors()->assertRedirect();
    $product->refresh();
    expect($product->price)->toEqual(0)
        ->and($product->max_quantity)->toEqual(0)
        ->and($product->first_action)->toBeNull();
});

test('campaign copy with missing original image does not create a record', function (): void {
    $source = $this->campaign();
    $this->post(route('campaigns.store'), $this->campaignData() + ['source_campaign_id' => $source->id])
        ->assertSessionHasErrors('image');
    expect(Campaign::query()->count())->toBe(1)
        ->and(Storage::disk('public')->allFiles())->toBeEmpty()
        ->and($source->fresh()->image)->toBe('campaigns/source.png');
});

test('unavailable duplicate sources are not accepted', function (): void {
    $this->get(route('campaigns.create', ['duplicate' => 999999]))->assertNotFound();
    $this->get(route('products.create', ['duplicate' => 999999]))->assertNotFound();
    $this->post(route('campaigns.store'), $this->campaignData() + ['source_campaign_id' => 999999])
        ->assertSessionHasErrors('source_campaign_id');
    expect(Campaign::query()->count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBeEmpty();
});

test('duplicate sources and relations from another tenant database are not available', function (): void {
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

        expect(Campaign::query()->count())->toBe(1)
            ->and(Product::query()->count())->toBe(0)
            ->and(Storage::disk('public')->allFiles())->toBeEmpty();
        foreach (['campaigns', 'products', 'partners'] as $table) {
            expect(DB::connection('other_tenant')->table($table)->count())->toBe(1);
        }
    } finally {
        DB::purge('other_tenant');
    }
});

test('customer cannot open or save copies', function (): void {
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
    expect(Campaign::query()->count())->toBe(1)
        ->and(Product::query()->count())->toBe(1);
});
