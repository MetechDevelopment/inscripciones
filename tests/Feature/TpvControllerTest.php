<?php

namespace Tests\Feature;

use App\Http\Controllers\TpvController;
use App\Models\Campaign;
use App\Models\Checkout;
use App\Models\Client;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Mockery;
use Omnipay\Common\Message\ResponseInterface;
use PHPUnit\Framework\Assert;
use Tests\TestCase;

abstract class TpvControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function createCheckoutScenario(string $status): Checkout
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

        $product = Product::query()->create([
            'product_id' => 'SKU-001',
            'name' => 'Evento',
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

        $user = User::factory()->create([
            'role' => 'customer',
        ]);

        $checkout = Checkout::query()->create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'amount' => 120,
            'quantity' => 1,
            'method' => 'card',
            'token' => 'tpv-token-'.$status,
            'status' => $status,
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

        return $checkout;
    }

    protected function makeCheckoutDouble(
        bool $successful,
        string $status,
        bool $canApplyPay = true,
        string $message = 'OK'
    ): FakeCheckout {
        return (new FakeCheckout)->configure(
            successful: $successful,
            status: $status,
            canApplyPay: $canApplyPay,
            message: $message
        );
    }
}

pest()->extend(TpvControllerTest::class);

test('notify ignores invalid payload and keeps checkout unchanged', function (): void {
    $checkout = $this->createCheckoutScenario(status: 'processing');

    $response = $this
        ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
        ->post(route('tpv.notify', ['checkout' => $checkout]), []);

    $response->assertNoContent();

    $checkout->refresh();

    expect($checkout->status)->toBe('processing')
        ->and($checkout->tpv)->toBeNull();
});

test('notify is idempotent for already paid checkouts', function (): void {
    $checkout = $this->createCheckoutScenario(status: 'paid');

    $response = $this
        ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
        ->post(route('tpv.notify', ['checkout' => $checkout]), [
            'Ds_MerchantParameters' => 'dummy',
            'Ds_Signature' => 'dummy',
            'Ds_SignatureVersion' => 'HMAC_SHA256_V1',
        ]);

    $response->assertNoContent();

    $checkout->refresh();

    expect($checkout->status)->toBe('paid');
});

test('return with transfer method renders success view', function (): void {
    Notification::fake();

    $checkout = $this->createCheckoutScenario(status: 'processing');

    $response = $this
        ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
        ->get(route('tpv.return', [
            'checkout' => $checkout,
            'method' => 'transfer',
            't' => $checkout->token,
        ]));

    $response->assertOk();
    $response->assertViewIs('payments.success');

    $checkout->refresh();
    expect($checkout->method)->toBe('transfer');
});

test('return with transfer method requires valid checkout token', function (): void {
    Notification::fake();

    $checkout = $this->createCheckoutScenario(status: 'processing');

    $response = $this
        ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
        ->get(route('tpv.return', [
            'checkout' => $checkout,
            'method' => 'transfer',
            't' => 'invalid-token',
        ]));

    $response->assertNotFound();

    $checkout->refresh();
    expect($checkout->method)->toBe('card')
        ->and($checkout->status)->toBe('processing');
});

test('return for unpaid checkout renders error view', function (): void {
    $checkout = $this->createCheckoutScenario(status: 'processing');

    $response = $this
        ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
        ->get(route('tpv.return', ['checkout' => $checkout, 't' => $checkout->token]));

    $response->assertOk();
    $response->assertViewIs('payments.error');
});

test('notify with failed tpv response regenerates id when processing', function (): void {
    $checkout = $this->makeCheckoutDouble(
        successful: false,
        status: 'processing',
        message: 'SIS0051 Error de firma'
    );

    $request = Request::create('/tpv/notify/1', 'POST', [
        'Ds_MerchantParameters' => 'payload',
        'Ds_Signature' => 'signature',
        'Ds_SignatureVersion' => 'HMAC_SHA256_V1',
    ]);

    $response = resolve(TpvController::class)->notify($request, $checkout);

    expect($response->getStatusCode())->toBe(204)
        ->and($checkout->getAttribute('tpv'))->toBe('SIS0051 Error de firma')
        ->and($checkout->wasRegenerated)->toBeTrue()
        ->and($checkout->saveCalls)->toBe(1);
});

test('notify with failed tpv response does not regenerate when not processing', function (): void {
    $checkout = $this->makeCheckoutDouble(
        successful: false,
        status: 'denied',
        message: 'KO'
    );

    $request = Request::create('/tpv/notify/1', 'POST', [
        'Ds_MerchantParameters' => 'payload',
        'Ds_Signature' => 'signature',
        'Ds_SignatureVersion' => 'HMAC_SHA256_V1',
    ]);

    $response = resolve(TpvController::class)->notify($request, $checkout);

    expect($response->getStatusCode())->toBe(204)
        ->and($checkout->getAttribute('tpv'))->toBe('KO')
        ->and($checkout->wasRegenerated)->toBeFalse()
        ->and($checkout->saveCalls)->toBe(1);
});

test('notify with successful tpv response applies pay and never regenerates id', function (): void {
    $checkout = $this->makeCheckoutDouble(
        successful: true,
        status: 'processing',
        canApplyPay: true
    );

    $request = Request::create('/tpv/notify/1', 'POST', [
        'Ds_MerchantParameters' => 'payload',
        'Ds_Signature' => 'signature',
        'Ds_SignatureVersion' => 'HMAC_SHA256_V1',
    ]);

    $response = resolve(TpvController::class)->notify($request, $checkout);

    expect($response->getStatusCode())->toBe(204)
        ->and($checkout->appliedTransitions)->toBe(['pay'])
        ->and($checkout->wasRegenerated)->toBeFalse()
        ->and($checkout->saveCalls)->toBe(1);
});

class FakeCheckout extends Checkout
{
    public bool $wasRegenerated = false;

    /** @var array<int, string> */
    public array $appliedTransitions = [];

    public int $saveCalls = 0;

    private bool $successful;

    private bool $canApplyPay;

    private string $responseMessage;

    public function configure(bool $successful, string $status, bool $canApplyPay, string $message): self
    {
        $this->successful = $successful;
        $this->canApplyPay = $canApplyPay;
        $this->responseMessage = $message;
        $this->status = $status;
        $this->id = 999;
        $this->tpv = null;

        return $this;
    }

    public function gatewayResponse(): ResponseInterface
    {
        $response = Mockery::mock(ResponseInterface::class);
        Assert::assertInstanceOf(ResponseInterface::class, $response);
        $response->shouldReceive('isSuccessful')->andReturn($this->successful);
        $response->shouldReceive('getMessage')->andReturn($this->responseMessage);

        return $response;
    }

    /** @param array<array-key, mixed> $context */
    public function canApply(mixed $transition, mixed $context = []): bool
    {
        if ($transition === 'pay') {
            return $this->canApplyPay;
        }

        return true;
    }

    /** @param array<array-key, mixed> $context */
    public function apply(mixed $transition, mixed $soft = false, mixed $context = []): bool
    {
        $this->appliedTransitions[] = (string) $transition;

        if ($transition === 'pay') {
            $this->status = 'paid';
        }

        return true;
    }

    public function save(array $options = []): bool
    {
        $this->saveCalls++;

        return true;
    }

    public function regenerateId(): static
    {
        $this->wasRegenerated = true;

        return $this;
    }
}
