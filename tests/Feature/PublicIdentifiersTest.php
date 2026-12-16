<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Tests\CreatesPublicCheckout;
use Tests\TestCase;

abstract class PublicIdentifiersTest extends TestCase
{
    use CreatesPublicCheckout;
}

pest()->extend(PublicIdentifiersTest::class);

test('models generate unique ulids without changing internal keys or credentials', function (): void {
    $checkout = $this->publicCheckout();
    $this->removeLegacyCheckoutProductColumn();
    $checkout->refresh()->update(['status' => 'processing']);
    $address = $checkout->user->addresses()->create($this->publicBillingData());
    $registration = $checkout->registrations()->sole();
    $models = [$checkout, $checkout->user, $checkout->campaign, $checkout->products->sole(), $registration, $address];

    foreach ($models as $model) {
        expect($model->getKey())->toBeInt()
            ->and($model->getRouteKeyName())->toBe('id')
            ->and(Str::isUlid($model->public_id))->toBeTrue()
            ->and($model->public_id)->not->toBe((string) $model->id);
    }
    expect(array_unique(array_map(fn ($model) => $model->public_id, $models)))->toHaveSameSize($models)
        ->and($checkout->token)->toMatch('/^[a-zA-Z0-9]{64}$/')
        ->and($registration->unique_id)->toMatch('/^[a-zA-Z0-9]{64}$/')
        ->and($checkout->token)->not->toBe($checkout->public_id)
        ->and($registration->unique_id)->not->toBe($registration->public_id);

    $replacement = $checkout->regenerateId();
    expect($replacement->id)->not->toBe($checkout->id)
        ->and($replacement->public_id)->not->toBe($checkout->public_id)
        ->and($replacement->token)->toBe($checkout->token)
        ->and($registration->fresh()->checkout_id)->toBe($replacement->id);
});

test('migration backfills ids and rotates only public access credentials', function (): void {
    $checkout = $this->publicCheckout();
    $address = $checkout->user->addresses()->create($this->publicBillingData());
    $registration = $checkout->registrations()->sole();
    $campaign = $checkout->campaign;
    $sanctum = $checkout->user->createToken('existing')->accessToken;
    $models = [$checkout, $checkout->user, $campaign, $checkout->products->sole(), $registration, $address];
    $original = $checkout->user->getAttributes();
    unset($original['public_id']);
    $migration = require database_path('migrations/2026_12_15_115936_add_public_ids_and_rotate_public_access_credentials.php');
    $migration->down();
    $migration->up();

    foreach ($models as $model) {
        $fresh = $model->fresh();
        expect($fresh->id)->toBe($model->id)
            ->and(Str::isUlid($fresh->public_id))->toBeTrue()
            ->and($fresh->public_id)->not->toBe($model->public_id);
    }
    expect($checkout->fresh()->token)->not->toBe($checkout->token)
        ->and($registration->fresh()->unique_id)->not->toBe($registration->unique_id)
        ->and(strlen($checkout->fresh()->token))->toBe(64)
        ->and(strlen($registration->fresh()->unique_id))->toBe(64)
        ->and($campaign->fresh()->registration_token_hash)->toBe($campaign->registration_token_hash)
        ->and($sanctum->fresh()->token)->toBe($sanctum->token);
    $attributes = $checkout->user->fresh()->getAttributes();
    unset($attributes['public_id']);
    expect($attributes)->toEqual($original)
        ->and($registration->fresh()->checkout_id)->toBe($checkout->id)
        ->and($address->fresh()->user_id)->toBe($checkout->user_id);
});

test('checkout emails generate public urls in html and plain text', function (): void {
    $checkout = $this->publicCheckout();
    $url = route('checkouts', ['checkout' => $checkout, 't' => $checkout->token]);
    foreach ([
        'emails.eia.checkouts.accepted',
        'emails.eia.checkouts.accepted_plain',
        'emails.eia.checkouts.claim',
        'emails.eia.checkouts.claim_plain',
        'emails.luxury.checkouts.accepted',
        'emails.luxury.checkouts.accepted_plain',
        'emails.luxury.checkouts.claim',
        'emails.luxury.checkouts.claim_plain',
        'emails.mejores.checkouts.accepted',
        'emails.mejores.checkouts.accepted_plain',
        'emails.mejores.checkouts.claim',
        'emails.mejores.checkouts.claim_plain',
        'emails.premiosfondos.checkouts.accepted',
        'emails.premiosfondos.checkouts.accepted_plain',
        'emails.premiosfondos.checkouts.claim',
        'emails.premiosfondos.checkouts.claim_plain',
        'emails.premiosjuridico.checkouts.accepted',
        'emails.premiosjuridico.checkouts.accepted_plain',
        'emails.premiosjuridico.checkouts.claim',
        'emails.premiosjuridico.checkouts.claim_plain',
        'emails.foro-old.checkouts.accepted',
        'emails.foro-old.checkouts.accepted_plain',
    ] as $view) {
        $html = view($view, ['checkout' => $checkout])->render();
        expect($html)->toContain($url)->not->toContain('/checkouts/'.$checkout->id.'?');
    }
});

test('public ids have database uniqueness constraints', function (): void {
    $first = User::factory()->create();
    $second = User::factory()->create();

    $this->expectException(QueryException::class);
    $second->public_id = $first->public_id;
    $second->save();
});

test('public ids cannot be removed from persisted records', function (): void {
    $user = User::factory()->create();
    expect(fn () => User::query()->whereKey($user->id)->update(['public_id' => null]))->toThrow(QueryException::class);
});

test('public calendar and legal pages reject numeric ids', function (): void {
    $checkout = $this->publicCheckout();
    $product = $checkout->products->sole();
    $campaign = $checkout->campaign;

    $this->get(route('calendar.show', ['product' => $product]))->assertOk();
    $this->get(route('calendar.show', ['product' => $product->id]))->assertNotFound();
    foreach (['terminos-y-condiciones', 'politica-de-privacidad'] as $name) {
        $this->get(route($name, ['c' => $campaign->public_id]))->assertOk();
        $this->getJson(route($name, ['c' => $campaign->id]))->assertUnprocessable()->assertJsonValidationErrors('c');
    }
    expect(route('calendar.show', $product))->toContain('/calendar/'.$product->public_id)
        ->and(route('products.show', $product))->toContain('/products/'.$product->id)
        ->and(route('campaigns.edit', $campaign))->toContain('/campaigns/'.$campaign->id);
});
