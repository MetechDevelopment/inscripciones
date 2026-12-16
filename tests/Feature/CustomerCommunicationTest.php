<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Checkout;
use App\Models\Partner;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Str;
use Tests\TestCase;

pest()->extend(TestCase::class);

test('paid emails preserve event links without password instructions', function (string $folder, string $format, string $mode): void {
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

    $view = 'emails.'.$folder.'.checkouts.'.$format;
    $this->assertTrue(view()->exists($view), $view);
    $html = view($view, ['checkout' => $checkout])->render();

    expect($html)->toContain('Fixture Attendee')
        ->toContain(route('calendar.show', $product))->not->toContain('/password/reset')->not->toContain('/forgot-password')->not->toContain('contraseña');
    if ($mode === 'presencial') {
        expect($html)->toContain(route('tickets.show.checkout', ['checkout' => $checkout, 'token' => $checkout->token]));
    }
})->with('paidTemplates');

dataset('paidTemplates', function (): array {
    $cases = [];
    foreach (['jornadacf', 'ennova', 'pilares', 'gmp', 'superacion', 'beauty', 'marcaforum', 'energiayfelicidad'] as $folder) {
        foreach (['paid', 'paid_plain'] as $format) {
            foreach (['online', 'presencial'] as $mode) {
                $cases[$folder.' '.$format.' '.$mode] = [$folder, $format, $mode];
            }
        }
    }

    return $cases;
});
