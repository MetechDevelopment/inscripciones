<?php

namespace Tests\Feature;

use App\Mail\CheckoutPaid;
use App\Models\Campaign;
use App\Models\Checkout;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Registration;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

class CheckoutPaidCodesTest extends TestCase
{
    use DatabaseTransactions;

    private string $originalAppUrl;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalAppUrl = config('app.url');
    }

    protected function tearDown(): void
    {
        URL::forceRootUrl(null);
        config(['app.url' => $this->originalAppUrl]);

        parent::tearDown();
    }

    public function test_null_campaign_counter_disables_code_assignment(): void
    {
        $campaign = $this->createCampaign(null);
        [$checkout, $registrations] = $this->createCheckout($campaign, 2);

        $mail = (new CheckoutPaid($checkout))->build();

        $this->assertSame([], $mail->registrations->pluck('paid_code')->all());
        $this->assertSame(
            [null, null],
            $registrations->map(fn (Registration $registration) => $registration->fresh()->paid_code)->all()
        );
        $this->assertNull($campaign->fresh()->paid_code_counter);
    }

    public function test_paid_codes_are_sequential_and_retries_do_not_advance_the_counter(): void
    {
        $campaign = $this->createCampaign(0);
        [$checkout, $registrations] = $this->createCheckout($campaign, 5);

        $mail = (new CheckoutPaid($checkout))->build();

        $expected = ['LUX_01', 'LUX_02', 'LUX_03', 'LUX_04', 'LUX_05'];
        $this->assertSame($expected, $mail->registrations->pluck('paid_code')->all());
        $this->assertSame(
            $expected,
            $registrations->map(fn (Registration $registration) => $registration->fresh()->paid_code)->all()
        );
        $this->assertEquals(5, $campaign->fresh()->paid_code_counter);

        $retry = (new CheckoutPaid($checkout->fresh()))->build();

        $this->assertSame($expected, $retry->registrations->pluck('paid_code')->all());
        $this->assertEquals(5, $campaign->fresh()->paid_code_counter);
    }

    public function test_paid_codes_continue_without_a_two_digit_limit(): void
    {
        $campaign = $this->createCampaign(98);
        [$checkout] = $this->createCheckout($campaign, 2);

        $mail = (new CheckoutPaid($checkout))->build();

        $this->assertSame(['LUX_99', 'LUX_100'], $mail->registrations->pluck('paid_code')->all());
        $this->assertEquals(100, $campaign->fresh()->paid_code_counter);
    }

    public function test_successive_checkouts_continue_the_same_campaign_sequence(): void
    {
        $campaign = $this->createCampaign(0);
        [$firstCheckout] = $this->createCheckout($campaign, 1);
        [$secondCheckout] = $this->createCheckout($campaign, 1);

        $first = (new CheckoutPaid($firstCheckout))->build();
        $second = (new CheckoutPaid($secondCheckout))->build();

        $this->assertSame(['LUX_01'], $first->registrations->pluck('paid_code')->all());
        $this->assertSame(['LUX_02'], $second->registrations->pluck('paid_code')->all());
        $this->assertEquals(2, $campaign->fresh()->paid_code_counter);
    }

    public function test_unpaid_free_and_other_campaign_registrations_do_not_consume_codes(): void
    {
        $campaign = $this->createCampaign(0);
        [$unpaidCheckout, $unpaidRegistrations] = $this->createCheckout($campaign, 1, 'pending');
        [$freeCheckout, $freeRegistrations] = $this->createCheckout($campaign, 1, 'paid', 0);

        (new CheckoutPaid($unpaidCheckout))->build();
        (new CheckoutPaid($freeCheckout))->build();

        $this->assertNull($unpaidRegistrations->first()->fresh()->paid_code);
        $this->assertNull($freeRegistrations->first()->fresh()->paid_code);
        $this->assertEquals(0, $campaign->fresh()->paid_code_counter);

        $otherCampaign = $this->createCampaign(0);
        $primaryProduct = $this->createProduct($campaign);
        $otherProduct = $this->createProduct($otherCampaign);
        [$checkout, $registrations] = $this->createCheckout($campaign, 0, 'paid', 100, $primaryProduct);
        $user = $checkout->user;
        $primaryRegistration = $this->createRegistration($checkout, $user, $primaryProduct);
        $otherRegistration = $this->createRegistration($checkout, $user, $otherProduct);
        $checkout->setRelation('products', collect([$primaryProduct, $otherProduct]));

        $mail = (new CheckoutPaid($checkout))->build();

        $this->assertSame([$primaryRegistration->id], $mail->registrations->pluck('id')->all());
        $this->assertSame('LUX_01', $primaryRegistration->fresh()->paid_code);
        $this->assertNull($otherRegistration->fresh()->paid_code);
        $this->assertEquals(1, $campaign->fresh()->paid_code_counter);
        $this->assertEquals(0, $otherCampaign->fresh()->paid_code_counter);
    }

    public function test_duplicate_code_rolls_back_registration_updates_and_counter(): void
    {
        $campaign = $this->createCampaign(0);
        [$existingCheckout, $existingRegistrations] = $this->createCheckout($campaign, 1);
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

        $this->assertSame(
            [null, null],
            $registrations->map(fn (Registration $registration) => $registration->fresh()->paid_code)->all()
        );
        $this->assertEquals(0, $campaign->fresh()->paid_code_counter);
        $this->assertSame('LUX_02', $existingRegistration->fresh()->paid_code);
    }

    public function test_paid_html_and_text_render_each_code_with_the_same_fixed_link(): void
    {
        $campaign = $this->createCampaign(0);
        [$checkout] = $this->createCheckout($campaign, 1);
        $registrations = collect([
            (object) ['paid_code' => 'LUX_01'],
            (object) ['paid_code' => 'LUX_<02>'],
        ]);
        $url = 'https://compra.expansion.com/compras/lite/buy/offer/qQbzISAjDNA';
        $data = compact('checkout', 'registrations');

        $html = view('emails.luxury.checkouts.paid', $data)->render();
        $text = view('emails.luxury.checkouts.paid_plain', $data)->render();

        $this->assertSame(2, substr_count($html, $url));
        $this->assertSame(1, substr_count($text, $url));
        $this->assertStringContainsString('Cada inscripción incluye una suscripción anual a Expansión, valorada en 119 €.', $html);
        $this->assertStringContainsString('Cada inscripción incluye una suscripción anual a Expansión, valorada en 119 €.', $text);
        $this->assertSame(2, substr_count($html, 'Código de activación:'));
        $this->assertSame(2, substr_count($text, 'Código de activación:'));
        $this->assertSame(1, substr_count($html, 'Activa cada suscripción aquí con su código correspondiente:'));
        $this->assertSame(1, substr_count($text, 'Activa cada suscripción aquí con su código correspondiente:'));

        $singleData = [
            'checkout' => $checkout,
            'registrations' => collect([(object) ['paid_code' => 'LUX_01']]),
        ];
        $singleHtml = view('emails.luxury.checkouts.paid', $singleData)->render();
        $singleText = view('emails.luxury.checkouts.paid_plain', $singleData)->render();
        $this->assertSame(2, substr_count($singleHtml, $url));
        $this->assertSame(1, substr_count($singleText, $url));
        $this->assertSame(1, substr_count($singleHtml, 'Código de activación:'));
        $this->assertSame(1, substr_count($singleText, 'Código de activación:'));

        $this->assertStringContainsString('LUX_01', $html);
        $this->assertStringContainsString('LUX_&lt;02&gt;', $html);
        $this->assertStringContainsString('LUX_01', $text);
        $this->assertStringContainsString('LUX_&lt;02&gt;', $text);

        $empty = ['checkout' => $checkout, 'registrations' => collect()];
        $this->assertStringNotContainsString($url, view('emails.luxury.checkouts.paid', $empty)->render());
        $this->assertStringNotContainsString($url, view('emails.luxury.checkouts.paid_plain', $empty)->render());
    }

    private function createCampaign(?int $counter): Campaign
    {
        $partner = Partner::query()->firstOrFail();
        $partner->url = 'expansion.test';
        $partner->save();

        $id = DB::connection('tenant')->table('campaigns')->insertGetId([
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

    private function createProduct(Campaign $campaign): Product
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
     * @return array{Checkout, \Illuminate\Support\Collection<int, Registration>}
     */
    private function createCheckout(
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

    private function createRegistration(Checkout $checkout, User $user, Product $product): Registration
    {
        return Registration::query()->create([
            'user_id' => $user->id,
            'product_id' => $product->id,
            'checkout_id' => $checkout->id,
            'status' => 'paid',
        ]);
    }
}
