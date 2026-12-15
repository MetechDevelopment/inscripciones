<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Tests\CreatesPublicCheckout;
use Tests\TestCase;

class PublicIdentifiersTest extends TestCase
{
    use CreatesPublicCheckout;

    public function test_models_generate_unique_ulids_without_changing_internal_keys_or_credentials(): void
    {
        $checkout = $this->publicCheckout();
        $this->removeLegacyCheckoutProductColumn();
        $checkout->refresh()->update(['status' => 'processing']);
        $address = $checkout->user->addresses()->create($this->publicBillingData());
        $registration = $checkout->registrations()->sole();
        $models = [$checkout, $checkout->user, $checkout->campaign, $checkout->products->sole(), $registration, $address];

        foreach ($models as $model) {
            $this->assertIsInt($model->getKey());
            $this->assertSame('id', $model->getRouteKeyName());
            $this->assertTrue(Str::isUlid($model->public_id));
            $this->assertNotSame((string) $model->id, $model->public_id);
        }
        $this->assertCount(count($models), array_unique(array_map(fn ($model) => $model->public_id, $models)));
        $this->assertMatchesRegularExpression('/^[a-zA-Z0-9]{64}$/', $checkout->token);
        $this->assertMatchesRegularExpression('/^[a-zA-Z0-9]{64}$/', $registration->unique_id);
        $this->assertNotSame($checkout->public_id, $checkout->token);
        $this->assertNotSame($registration->public_id, $registration->unique_id);

        $replacement = $checkout->regenerateId();
        $this->assertNotSame($checkout->id, $replacement->id);
        $this->assertNotSame($checkout->public_id, $replacement->public_id);
        $this->assertSame($checkout->token, $replacement->token);
        $this->assertSame($replacement->id, $registration->fresh()->checkout_id);
    }

    public function test_migration_backfills_ids_and_rotates_only_public_access_credentials(): void
    {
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
            $this->assertSame($model->id, $fresh->id);
            $this->assertTrue(Str::isUlid($fresh->public_id));
            $this->assertNotSame($model->public_id, $fresh->public_id);
        }
        $this->assertNotSame($checkout->token, $checkout->fresh()->token);
        $this->assertNotSame($registration->unique_id, $registration->fresh()->unique_id);
        $this->assertSame(64, strlen($checkout->fresh()->token));
        $this->assertSame(64, strlen($registration->fresh()->unique_id));
        $this->assertSame($campaign->registration_token_hash, $campaign->fresh()->registration_token_hash);
        $this->assertSame($sanctum->token, $sanctum->fresh()->token);
        $attributes = $checkout->user->fresh()->getAttributes();
        unset($attributes['public_id']);
        $this->assertEquals($original, $attributes);
        $this->assertSame($checkout->id, $registration->fresh()->checkout_id);
        $this->assertSame($checkout->user_id, $address->fresh()->user_id);
    }

    public function test_checkout_emails_generate_public_urls_in_html_and_plain_text(): void
    {
        $checkout = $this->publicCheckout();
        $url = route('checkouts', ['checkout' => $checkout, 't' => $checkout->token]);
        foreach (['eia', 'luxury', 'mejores', 'premiosfondos', 'premiosjuridico', 'foro-old'] as $folder) {
            $types = $folder === 'foro-old' ? ['accepted'] : ['accepted', 'claim'];
            foreach ($types as $type) {
                foreach (['', '_plain'] as $suffix) {
                    $html = view('emails.'.$folder.'.checkouts.'.$type.$suffix, ['checkout' => $checkout])->render();
                    $this->assertStringContainsString($url, $html);
                    $this->assertStringNotContainsString('/checkouts/'.$checkout->id.'?', $html);
                }
            }
        }
    }

    public function test_public_ids_have_database_uniqueness_constraints(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();

        $this->expectException(QueryException::class);
        $second->public_id = $first->public_id;
        $second->save();
    }

    public function test_public_ids_cannot_be_removed_from_persisted_records(): void
    {
        $user = User::factory()->create();

        $this->expectException(QueryException::class);
        User::query()->whereKey($user->id)->update(['public_id' => null]);
    }

    public function test_public_calendar_and_legal_pages_reject_numeric_ids(): void
    {
        $checkout = $this->publicCheckout();
        $product = $checkout->products->sole();
        $campaign = $checkout->campaign;

        $this->get(route('calendar.show', ['product' => $product]))->assertOk();
        $this->get(route('calendar.show', ['product' => $product->id]))->assertNotFound();
        foreach (['terminos-y-condiciones', 'politica-de-privacidad'] as $name) {
            $this->get(route($name, ['c' => $campaign->public_id]))->assertOk();
            $this->getJson(route($name, ['c' => $campaign->id]))->assertUnprocessable()->assertJsonValidationErrors('c');
        }
        $this->assertStringContainsString('/calendar/'.$product->public_id, route('calendar.show', $product));
        $this->assertStringContainsString('/products/'.$product->id, route('products.show', $product));
        $this->assertStringContainsString('/campaigns/'.$campaign->id, route('campaigns.edit', $campaign));
    }
}
