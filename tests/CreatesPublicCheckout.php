<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Campaign;
use App\Models\Checkout;
use App\Models\Client;
use App\Models\Partner;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Str;

trait CreatesPublicCheckout
{
    protected function publicCheckout(): Checkout
    {
        $partner = Partner::query()->where('slug', 'expansion')->sole();
        Client::query()->whereKey($partner->client_id)->update(['slug' => 'unidadeditorial']);
        $campaign = Campaign::query()->create([
            'name' => 'Public checkout', 'folder' => 'luxury', 'partner_id' => $partner->id,
            'mailer' => 'array', 'from_address' => 'events@example.test', 'from_name' => 'Events',
            'url' => 'https://events.example.test', 'short_name' => 'PUBLIC',
            'conditions' => 'Conditions', 'legal' => 'Legal',
        ]);
        $product = Product::query()->create([
            'campaign_id' => $campaign->id, 'product_id' => (string) Str::uuid(), 'name' => 'Public event',
            'price' => 100, 'mode' => 'presencial', 'place' => 'Madrid',
            'start_date' => now()->addDay(), 'end_date' => now()->addDays(2),
        ]);
        $user = User::factory()->create(['role' => 'customer', 'password' => null]);
        $checkout = Checkout::query()->create([
            'product_id' => $product->id, 'user_id' => $user->id, 'amount' => 100,
            'quantity' => 1, 'method' => 'card', 'status' => 'accepted',
        ]);
        $checkout->registrations()->create([
            'product_id' => $product->id, 'user_id' => $user->id, 'status' => 'accepted',
        ]);

        return $checkout;
    }

    /** @return array<string, string> */
    protected function publicBillingData(): array
    {
        return [
            'name' => 'Billing buyer', 'tax_type' => 'NIF', 'tax_id' => '12345678Z',
            'street' => 'Test street', 'street_number' => '1', 'zip' => '28001',
            'city' => 'Madrid', 'state' => 'Madrid', 'country' => 'ES',
        ];
    }
}
