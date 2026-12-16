<?php

namespace Tests\Feature;

use App\Livewire\Registration\Table;
use App\Models\Checkout;
use App\Models\Product;
use App\Models\Registration;
use App\Models\User;
use App\Notifications\CheckoutAccepted;
use App\Notifications\CheckoutPaid;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(DatabaseTransactions::class);

test('acceptance uses checkout amount instead of current product price', function (float $productPrice, float $checkoutAmount, string $expectedStatus): void {
    Notification::fake();

    $campaignId = DB::table('campaigns')->insertGetId([
        'public_id' => strtolower((string) Str::ulid()),
        'name' => 'Test event',
        'folder' => 'luxury',
        'partner_id' => DB::table('partners')->where('slug', 'expansion')->value('id'),
        'mailer' => 'smtp',
        'from_address' => 'events@example.test',
        'from_name' => 'Test event',
        'url' => 'https://example.test',
        'short_name' => 'Test',
        'conditions' => 'Test conditions',
        'legal' => 'Test legal',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $product = Product::query()->create([
        'campaign_id' => $campaignId,
        'product_id' => (string) Str::uuid(),
        'name' => 'Test event',
        'price' => $productPrice,
        'start_date' => now()->addDay(),
        'end_date' => now()->addDays(2),
    ]);
    $user = User::factory()->create();
    $checkout = Checkout::query()->create([
        'product_id' => $product->id,
        'user_id' => $user->id,
        'amount' => $checkoutAmount,
        'method' => 'test',
        'token' => (string) Str::uuid(),
        'status' => 'new',
        'quantity' => 1,
    ]);
    $registration = Registration::query()->create([
        'product_id' => $product->id,
        'user_id' => $user->id,
        'checkout_id' => $checkout->id,
        'status' => 'new',
    ]);

    $table = new Table;
    $table->product = $product;
    $table->selectedRegistrations = [$registration->id];
    $table->acceptRegistrations();

    $checkout->refresh();
    expect($checkout->status)->toBe($expectedStatus)
        ->and($registration->fresh()->status)->toBe($expectedStatus)
        ->and($checkout->amount)->toEqual($checkoutAmount)
        ->and($table->selectedRegistrations)->toBeEmpty();

    if ($expectedStatus === 'paid') {
        expect($checkout->paid_at)->not->toBeNull()
            ->and($checkout->hasBillingData())->toBeFalse();
        Notification::assertSentTo($user, CheckoutPaid::class);
        Notification::assertNotSentTo($user, CheckoutAccepted::class);
    } else {
        expect($checkout->paid_at)->toBeNull();
        Notification::assertSentTo($user, CheckoutAccepted::class);
        Notification::assertNotSentTo($user, CheckoutPaid::class);
    }
})->with('checkoutAmounts');

dataset('checkoutAmounts', function (): array {
    return [
        'free checkout after event becomes paid' => [100, 0, 'paid'],
        'paid checkout for paid event' => [100, 100, 'accepted'],
        'free checkout for free event' => [0, 0, 'paid'],
        'paid checkout after event becomes free' => [0, 100, 'accepted'],
    ];
});
