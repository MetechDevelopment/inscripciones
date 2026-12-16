<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Mail\CheckoutCreated as CheckoutCreatedMail;
use App\Models\Campaign;
use App\Models\Checkout;
use App\Models\Product;
use App\Models\RegistrationAcknowledgement;
use App\Models\User;
use App\Notifications\CheckoutCreated;
use App\Services\MailSafetyLimits;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use PHPUnit\Framework\Assert;
use Tests\TestCase;

abstract class RegistrationAcknowledgementTest extends TestCase
{
    use DatabaseTransactions;

    /** @return array{Checkout, Product, Product} */
    protected function checkout(): array
    {
        $this->removeLegacyCheckoutProductColumn();
        $campaign = Campaign::query()->create([
            'name' => 'Test campaign', 'folder' => 'luxury',
            'partner_id' => DB::table('partners')->value('id'), 'mailer' => 'array',
            'from_address' => 'events@example.test', 'from_name' => 'Events',
            'url' => 'https://example.test', 'short_name' => 'Test', 'conditions' => '', 'legal' => '',
        ]);
        $products = [];
        foreach (['First event', 'Second event'] as $name) {
            $products[] = Product::query()->create([
                'campaign_id' => $campaign->id, 'product_id' => (string) Str::uuid(), 'name' => $name, 'price' => 0,
                'start_date' => now()->addDay(), 'end_date' => now()->addDays(2),
            ]);
        }
        $user = User::factory()->create();
        $checkout = Checkout::query()->create([
            'user_id' => $user->id, 'amount' => 0, 'method' => '', 'token' => 'test-checkout',
        ]);
        $checkout->registrations()->create(['user_id' => $user->id, 'product_id' => $products[0]->id]);

        return [$checkout, ...$products];
    }
}

pest()->extend(RegistrationAcknowledgementTest::class);

test('repeated acknowledgements are suppressed but new products are allowed', function (): void {
    [$checkout, $first, $second] = $this->checkout();
    $notification = new CheckoutCreated($checkout);
    expect($notification->shouldSend($checkout->user, 'mail'))->toBeTrue()
        ->and($notification->acknowledgementProductIds)->toBe([$first->id]);

    $repeat = new CheckoutCreated($checkout);
    expect($repeat->shouldSend($checkout->user, 'mail'))->toBeFalse();

    $checkout->registrations()->create(['user_id' => $checkout->user_id, 'product_id' => $second->id]);
    $mixed = new CheckoutCreated($checkout);
    expect($mixed->shouldSend($checkout->user, 'mail'))->toBeTrue()
        ->and($mixed->acknowledgementProductIds)->toBe([$second->id])
        ->and(RegistrationAcknowledgement::query()->count())->toBe(2);

    $mail = $mixed->toMail($checkout->user);
    expect($mail->checkout->products->modelKeys())->toBe([$second->id]);
    $mail->build();
    expect($mail->viewData['acknowledgementEventNames'])->toBe('Second event')
        ->and($mail->render())->toContain('Second event')
        ->and($mail->render())->not->toContain('First event')
        ->and($checkout->registrations()->count())->toBe(2);
});

test('all acknowledgement templates name only new events', function (): void {
    [$checkout, , $second] = $this->checkout();
    $checkout->registrations()->create(['user_id' => $checkout->user_id, 'product_id' => $second->id]);
    $mail = new CheckoutCreatedMail($checkout, [$second->id]);
    $mail->build();

    $data = $mail->viewData + ['checkout' => $mail->checkout];

    $templates = glob(resource_path('views/emails/*/checkouts/created*.blade.php'));
    Assert::assertNotFalse($templates);
    expect($templates)->not->toBeEmpty();

    foreach ($templates as $template) {
        $relative = substr($template, strlen(resource_path('views/')), -strlen('.blade.php'));
        $view = str_replace('/', '.', $relative);
        Assert::assertTrue(view()->exists($view), $view);
        $rendered = view($view, $data)->render();
        $this->assertStringContainsString('Second event', $rendered, $relative);
        $this->assertStringNotContainsString('First event', $rendered, $relative);
    }
});

test('budget block consumes the only acknowledgement attempt without removing registration', function (): void {
    [$checkout] = $this->checkout();
    config(['mail_limits.mail_per_minute' => 1]);
    Context::addHidden('api_mail', true);
    resolve(MailSafetyLimits::class)->reserveMail();
    $checkout->user->notifyNow(new CheckoutCreated($checkout));
    $transport = Mail::mailer('array')->getSymfonyTransport();
    Assert::assertInstanceOf(ArrayTransport::class, $transport);
    expect($transport->messages())->toBeEmpty()
        ->and($checkout->registrations()->count())->toBe(1);
    $this->travel(61)->seconds();
    $checkout->user->notifyNow(new CheckoutCreated($checkout));
    expect($transport->messages())->toBeEmpty();
});

test('actual notification transports only one acknowledgement for the same event', function (): void {
    [$checkout] = $this->checkout();
    $checkout->user->notifyNow(new CheckoutCreated($checkout));
    $checkout->user->notifyNow(new CheckoutCreated($checkout));

    $transport = Mail::mailer('array')->getSymfonyTransport();
    Assert::assertInstanceOf(ArrayTransport::class, $transport);
    expect($transport->messages())->toHaveCount(1);
});

test('deduplication is independent of checkout and recipient casing', function (): void {
    [$checkout, $first] = $this->checkout();
    expect((new CheckoutCreated($checkout))->shouldSend($checkout->user, 'mail'))->toBeTrue();

    $other = $checkout->replicate();
    $other->token = 'another-checkout';
    $other->save();
    $other->registrations()->create(['user_id' => $checkout->user_id, 'product_id' => $first->id]);
    $checkout->user->update(['email' => strtoupper($checkout->user->email)]);
    expect((new CheckoutCreated($other))->shouldSend($other->user, 'mail'))->toBeFalse();
});

test('unavailable deduplication storage blocks without deleting registration', function (): void {
    [$checkout] = $this->checkout();
    DB::statement('ALTER TABLE registration_acknowledgements RENAME TO unavailable_acknowledgements');

    expect((new CheckoutCreated($checkout))->shouldSend($checkout->user, 'mail'))->toBeFalse()
        ->and($checkout->registrations()->count())->toBe(1);
});
