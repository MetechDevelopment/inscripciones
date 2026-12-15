<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Checkout;
use App\Models\Partner;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CustomerCommunicationTest extends TestCase
{
    #[DataProvider('paidTemplates')]
    public function test_paid_emails_preserve_event_links_without_password_instructions(string $folder, string $format, string $mode): void
    {
        $partner = Partner::query()->where('slug', 'expansion')->firstOrFail();
        $campaign = Campaign::query()->forceCreate([
            'partner_id' => $partner->id,
            'folder' => $folder,
            'name' => 'Fixture event',
            'image' => 'event.png',
            'short_name' => 'Fixture',
            'url' => 'https://inscripciones.expansion.com.test',
            'conditions' => 'Fixture conditions',
            'legal' => 'Fixture legal',
            'from_name' => 'Fixture publisher',
            'from_address' => 'fixture@example.test',
            'mailer' => 'array',
        ]);
        $product = Product::query()->create([
            'campaign_id' => $campaign->id,
            'product_id' => 'fixture-product',
            'name' => 'Fixture event',
            'mode' => $mode,
            'start_date' => now()->addDay(),
            'end_date' => now()->addDays(2),
        ]);
        $user = new User(['name' => 'Fixture', 'last_name' => 'Attendee', 'role' => 'customer']);
        $checkout = new Checkout;
        $checkout->forceFill(['id' => 456, 'public_id' => strtolower((string) Str::ulid()), 'token' => 'fixture-checkout-token']);
        $checkout->setRelation('user', $user);
        $checkout->setRelation('products', collect([$product]));

        $html = view('emails.'.$folder.'.checkouts.'.$format, ['checkout' => $checkout])->render();

        $this->assertStringContainsString('Fixture Attendee', $html);
        $this->assertStringContainsString(route('calendar.show', $product), $html);
        $this->assertStringNotContainsString('/password/reset', $html);
        $this->assertStringNotContainsString('/forgot-password', $html);
        $this->assertStringNotContainsString('contraseña', $html);
        if ($mode === 'presencial') {
            $this->assertStringContainsString(route('tickets.show.checkout', ['checkout' => $checkout, 'token' => $checkout->token]), $html);
        }
    }

    public static function paidTemplates(): array
    {
        $cases = [];
        foreach (['jornadacf', 'ennova', 'pilares', 'gmp', 'superacion', 'beauty', 'marcaforum', 'energiayfelicidad'] as $folder) {
            foreach (['paid', 'paid_plain'] as $format) {
                foreach (['online', 'presencial'] as $mode) {
                    $cases[$folder.' '.$format.' '.$mode] = [$folder, $format, $mode];
                }
            }
        }

        return $cases;
    }
}
