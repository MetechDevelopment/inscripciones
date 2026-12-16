<?php

namespace Tests\Feature;

use App\Mail\CheckoutPaid;
use App\Models\Campaign;
use App\Models\Checkout;
use App\Models\Invoice;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Contracts\Mail\Factory;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use PHPUnit\Framework\Assert;
use Tests\TestCase;

abstract class CheckoutPaidCodesTest extends TestCase
{
    use DatabaseTransactions;

    protected string $originalAppUrl;

    protected function createCampaign(?int $counter): Campaign
    {
        $partner = Partner::query()->firstOrFail();
        $partner->url = 'expansion.test';
        $partner->save();

        $id = DB::connection('tenant')->table('campaigns')->insertGetId([
            'public_id' => strtolower((string) Str::ulid()),
            'name' => 'Test Luxury Forum',
            'folder' => 'luxury',
            'image' => 'luxury.png',
            'partner_id' => $partner->id,
            'mailer' => 'smtp',
            'from_address' => 'events@example.test',
            'from_name' => 'Luxury Forum',
            'url' => 'https://example.test',
            'short_name' => 'Luxury',
            'conditions' => 'Test conditions',
            'legal' => 'Test legal',
            'paid_code_counter' => $counter,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Campaign::query()->findOrFail($id);
    }

    protected function createProduct(Campaign $campaign): Product
    {
        return Product::query()->create([
            'product_id' => (string) Str::uuid(),
            'name' => 'Test ticket',
            'price' => 100,
            'start_date' => now()->addDay(),
            'end_date' => now()->addDays(2),
            'campaign_id' => $campaign->id,
        ]);
    }

    /**
     * @return array{Checkout, Collection<int, Registration>}
     */
    protected function createCheckout(
        Campaign $campaign,
        int $registrationCount,
        string $status = 'paid',
        float $amount = 100,
        ?Product $product = null,
    ): array {
        $product ??= $this->createProduct($campaign);
        $user = User::factory()->create();
        $checkout = Checkout::query()->create([
            'product_id' => $product->id,
            'user_id' => $user->id,
            'amount' => $amount,
            'method' => 'test',
            'token' => (string) Str::uuid(),
            'status' => $status,
            'quantity' => max($registrationCount, 1),
        ]);

        $registrations = collect();
        for ($i = 0; $i < $registrationCount; $i++) {
            $registrations->push($this->createRegistration($checkout, $user, $product));
        }

        $checkout->setRelation('products', collect([$product]));

        return [$checkout, $registrations];
    }

    protected function createRegistration(Checkout $checkout, User $user, Product $product): Registration
    {
        return Registration::query()->create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'checkout_id' => $checkout->id,
            'status' => 'paid',
        ]);
    }
}

pest()->extend(CheckoutPaidCodesTest::class);

beforeEach(function (): void {

    $this->originalAppUrl = config('app.url');
});

afterEach(function (): void {
    URL::forceRootUrl(null);
    config(['app.url' => $this->originalAppUrl]);
});

test('null campaign counter disables code assignment', function (): void {
    $campaign = $this->createCampaign(null);
    [$checkout, $registrations] = $this->createCheckout($campaign, 2);

    $mail = (new CheckoutPaid($checkout))->build();

    expect($mail->registrations->pluck('paid_code')->all())->toBe([])
        ->and($registrations->map(fn (Registration $registration) => $registration->fresh()->paid_code)->all())->toBe([null, null])
        ->and($campaign->fresh()->paid_code_counter)->toBeNull();
});

test('paid codes are sequential and retries do not advance the counter', function (): void {
    $campaign = $this->createCampaign(0);
    [$checkout, $registrations] = $this->createCheckout($campaign, 5);

    $mail = (new CheckoutPaid($checkout))->build();

    $expected = ['LUX_01', 'LUX_02', 'LUX_03', 'LUX_04', 'LUX_05'];
    expect($mail->registrations->pluck('paid_code')->all())->toBe($expected)
        ->and($registrations->map(fn (Registration $registration) => $registration->fresh()->paid_code)->all())->toBe($expected)
        ->and($campaign->fresh()->paid_code_counter)->toEqual(5);

    $retry = (new CheckoutPaid($checkout->fresh()))->build();

    expect($retry->registrations->pluck('paid_code')->all())->toBe($expected)
        ->and($campaign->fresh()->paid_code_counter)->toEqual(5);
});

test('paid codes continue without a two digit limit', function (): void {
    $campaign = $this->createCampaign(98);
    [$checkout] = $this->createCheckout($campaign, 2);

    $mail = (new CheckoutPaid($checkout))->build();

    expect($mail->registrations->pluck('paid_code')->all())->toBe(['LUX_99', 'LUX_100'])
        ->and($campaign->fresh()->paid_code_counter)->toEqual(100);
});

test('successive checkouts continue the same campaign sequence', function (): void {
    $campaign = $this->createCampaign(0);
    [$firstCheckout] = $this->createCheckout($campaign, 1);
    [$secondCheckout] = $this->createCheckout($campaign, 1);

    $first = (new CheckoutPaid($firstCheckout))->build();
    $second = (new CheckoutPaid($secondCheckout))->build();

    expect($first->registrations->pluck('paid_code')->all())->toBe(['LUX_01'])
        ->and($second->registrations->pluck('paid_code')->all())->toBe(['LUX_02'])
        ->and($campaign->fresh()->paid_code_counter)->toEqual(2);
});

test('unpaid free and other campaign registrations do not consume codes', function (): void {
    $campaign = $this->createCampaign(0);
    [$unpaidCheckout, $unpaidRegistrations] = $this->createCheckout($campaign, 1, 'pending');
    [$freeCheckout, $freeRegistrations] = $this->createCheckout($campaign, 1, 'paid', 0);

    (new CheckoutPaid($unpaidCheckout))->build();
    (new CheckoutPaid($freeCheckout))->build();

    expect($unpaidRegistrations->first()->fresh()->paid_code)->toBeNull()
        ->and($freeRegistrations->first()->fresh()->paid_code)->toBeNull()
        ->and($campaign->fresh()->paid_code_counter)->toEqual(0);

    $otherCampaign = $this->createCampaign(0);
    $primaryProduct = $this->createProduct($campaign);
    $otherProduct = $this->createProduct($otherCampaign);
    [$checkout] = $this->createCheckout($campaign, 0, 'paid', 100, $primaryProduct);
    $user = $checkout->user;
    $primaryRegistration = $this->createRegistration($checkout, $user, $primaryProduct);
    $otherRegistration = $this->createRegistration($checkout, $user, $otherProduct);
    $checkout->setRelation('products', collect([$primaryProduct, $otherProduct]));

    $mail = (new CheckoutPaid($checkout))->build();

    expect($mail->registrations->pluck('id')->all())->toBe([$primaryRegistration->id])
        ->and($primaryRegistration->fresh()->paid_code)->toBe('LUX_01')
        ->and($otherRegistration->fresh()->paid_code)->toBeNull()
        ->and($campaign->fresh()->paid_code_counter)->toEqual(1)
        ->and($otherCampaign->fresh()->paid_code_counter)->toEqual(0);
});

test('duplicate code rolls back registration updates and counter', function (): void {
    $campaign = $this->createCampaign(0);
    [, $existingRegistrations] = $this->createCheckout($campaign, 1);
    $existingRegistration = $existingRegistrations->first();
    $existingRegistration->paid_code = 'LUX_02';
    $existingRegistration->save();

    [$checkout, $registrations] = $this->createCheckout($campaign, 2);

    try {
        (new CheckoutPaid($checkout))->build();
        $this->fail('Expected the unique paid-code index to reject the duplicate.');
    } catch (QueryException) {
        // The failed reservation must roll back the earlier code in this checkout too.
    }

    expect($registrations->map(fn (Registration $registration) => $registration->fresh()->paid_code)->all())->toBe([null, null])
        ->and($campaign->fresh()->paid_code_counter)->toEqual(0)
        ->and($existingRegistration->fresh()->paid_code)->toBe('LUX_02');
});

test('paid html and text render each code with the same fixed link', function (): void {
    $campaign = $this->createCampaign(0);
    [$checkout] = $this->createCheckout($campaign, 1);
    $registrations = collect([
        (object) ['paid_code' => 'LUX_01'],
        (object) ['paid_code' => 'LUX_<02>'],
    ]);
    $url = 'https://compra.expansion.com/compras/lite/buy/offer/qQbzISAjDNA';
    $data = ['checkout' => $checkout, 'registrations' => $registrations];

    $html = view('emails.luxury.checkouts.paid', $data)->render();
    $text = view('emails.luxury.checkouts.paid_plain', $data)->render();

    expect(substr_count($html, $url))->toBe(2)
        ->and(substr_count($text, $url))->toBe(1)
        ->and(Str::squish(strip_tags($html)))->toContain('Cada inscripción incluye una suscripción anual a Expansión, valorada en 119 €.')
        ->and($text)->toContain('Cada inscripción incluye una suscripción anual a Expansión, valorada en 119 €.')
        ->and(substr_count($html, 'Código de activación:'))->toBe(2)
        ->and(substr_count($text, 'Código de activación:'))->toBe(2)
        ->and(substr_count($html, 'Activa cada suscripción aquí con su código correspondiente:'))->toBe(1)
        ->and(substr_count($text, 'Activa cada suscripción aquí con su código correspondiente:'))->toBe(1);

    $singleData = [
        'checkout' => $checkout,
        'registrations' => collect([(object) ['paid_code' => 'LUX_01']]),
    ];
    $singleHtml = view('emails.luxury.checkouts.paid', $singleData)->render();
    $singleText = view('emails.luxury.checkouts.paid_plain', $singleData)->render();
    expect(substr_count($singleHtml, $url))->toBe(2)
        ->and(substr_count($singleText, $url))->toBe(1)
        ->and(substr_count($singleHtml, 'Código de activación:'))->toBe(1)
        ->and(substr_count($singleText, 'Código de activación:'))->toBe(1)
        ->and($html)->toContain('LUX_01')
        ->toContain('LUX_&lt;02&gt;')
        ->and($text)->toContain('LUX_01')
        ->toContain('LUX_&lt;02&gt;');

    $empty = ['checkout' => $checkout, 'registrations' => collect()];
    expect(view('emails.luxury.checkouts.paid', $empty)->render())->not->toContain($url)
        ->and(view('emails.luxury.checkouts.paid_plain', $empty)->render())->not->toContain($url);
});

test('ennova payment and denial emails use diario medico', function (): void {
    $campaign = $this->createCampaign(null);
    [$checkout, $registrations] = $this->createCheckout($campaign, 1);
    $data = ['checkout' => $checkout, 'registration' => $registrations->first()];

    foreach (['checkouts.paid', 'registrations.denied'] as $template) {
        foreach (['', '_plain'] as $suffix) {
            $rendered = view('emails.ennova.'.$template.$suffix, $data)->render();

            expect($rendered)->toContain('Diario Médico')->not->toContain('Diario Médicoo')->not->toContain('Correo Farmacéutico');
        }
    }
});

test('master email updates render in html and plain text', function (): void {
    $campaign = $this->createCampaign(null);
    [$checkout] = $this->createCheckout($campaign, 1);

    foreach (['', '_plain'] as $suffix) {
        $paid = view('emails.pilares.checkouts.paid'.$suffix, ['checkout' => $checkout])->render();
        expect($paid)->toContain('15 de diciembre')
            ->toContain('https://pilaresdelasalud.unidadeditorial.es/3-edicion/')->not->toContain('20 de enero');

        $cancelled = view('emails.eia.checkouts.cancelled'.$suffix, ['checkout' => $checkout])->render();
        expect($cancelled)->toContain('cancelada debido a que no se ha recibido el pago correspondiente.');
    }
});

test('a queued payment email checks current product dates when sent', function (): void {
    $this->freezeSecond();
    $campaign = $this->createCampaign(null);
    [$checkout] = $this->createCheckout($campaign, 1);
    $additionalProduct = $this->createProduct($campaign);
    $this->createRegistration($checkout, $checkout->user, $additionalProduct);
    $job = new SendQueuedMailable((new CheckoutPaid($checkout))->to('recipient@example.test')->mailer('array'));

    $additionalProduct->update(['end_date' => now()]);
    $job->handle(resolve(Factory::class));
    $transport = Mail::mailer('array')->getSymfonyTransport();
    Assert::assertInstanceOf(ArrayTransport::class, $transport);
    expect($transport->messages())->toHaveCount(1);

    $this->travel(1)->seconds();
    $job->handle(resolve(Factory::class));
    expect($transport->messages())->toHaveCount(1);
});

test('invoice and registration messages respect their own product scope', function (): void {
    $campaign = $this->createCampaign(null);
    [$checkout, $registrations] = $this->createCheckout($campaign, 1);
    $expired = $this->createProduct($campaign);
    $expired->update(['end_date' => now()->subDay()]);

    $checkout->update(['product_id' => $expired->id]);
    $invoice = new Invoice;
    $invoice->setRelation('checkout', $checkout);

    $expiredRegistration = $this->createRegistration($checkout, $checkout->user, $expired);
    $mailer = Mail::mailer('array');
    $send = fn (array $context) => $mailer->send(['raw' => 'Mensaje de prueba'], $context, fn ($message) => $message->to('recipient@example.test')->subject('Prueba'));

    expect($send(['invoice' => $invoice]))->toBeNull()
        ->and($send(['registration' => $expiredRegistration]))->toBeNull()
        ->and($send(['registration' => $registrations->first()]))->not->toBeNull()
        ->and($send([]))->not->toBeNull();
    $expiredRegistration->delete();
    expect($send(['checkout' => $checkout]))->toBeNull();
    $transport = $mailer->getSymfonyTransport();
    Assert::assertInstanceOf(ArrayTransport::class, $transport);
    expect($transport->messages())->toHaveCount(2);
});
