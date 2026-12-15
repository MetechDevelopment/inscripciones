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
use Tests\TestCase;

class RegistrationAcknowledgementTest extends TestCase
{
    use DatabaseTransactions;

    public function test_repeated_acknowledgements_are_suppressed_but_new_products_are_allowed(): void
    {
        [$checkout, $first, $second] = $this->checkout();
        $notification = new CheckoutCreated($checkout);
        $this->assertTrue($notification->shouldSend($checkout->user, 'mail'));
        $this->assertSame([$first->id], $notification->acknowledgementProductIds);

        $repeat = new CheckoutCreated($checkout);
        $this->assertFalse($repeat->shouldSend($checkout->user, 'mail'));

        $checkout->registrations()->create(['user_id' => $checkout->user_id, 'product_id' => $second->id]);
        $mixed = new CheckoutCreated($checkout);
        $this->assertTrue($mixed->shouldSend($checkout->user, 'mail'));
        $this->assertSame([$second->id], $mixed->acknowledgementProductIds);
        $this->assertSame(2, RegistrationAcknowledgement::query()->count());

        $mail = $mixed->toMail($checkout->user);
        $this->assertInstanceOf(CheckoutCreatedMail::class, $mail);
        $this->assertSame([$second->id], $mail->checkout->products->modelKeys());
        $mail->build();
        $this->assertSame('Second event', $mail->viewData['acknowledgementEventNames']);
        $this->assertStringContainsString('Second event', $mail->render());
        $this->assertStringNotContainsString('First event', $mail->render());
        $this->assertSame(2, $checkout->registrations()->count());
    }

    public function test_all_acknowledgement_templates_name_only_new_events(): void
    {
        [$checkout, $first, $second] = $this->checkout();
        $checkout->registrations()->create(['user_id' => $checkout->user_id, 'product_id' => $second->id]);
        $mail = new CheckoutCreatedMail($checkout, [$second->id]);
        $mail->build();

        $data = $mail->viewData + ['checkout' => $mail->checkout];

        foreach (glob(resource_path('views/emails/*/checkouts/created*.blade.php')) as $template) {
            $relative = substr($template, strlen(resource_path('views/')), -strlen('.blade.php'));
            $rendered = view(str_replace('/', '.', $relative), $data)->render();
            $this->assertStringContainsString('Second event', $rendered, $relative);
            $this->assertStringNotContainsString('First event', $rendered, $relative);
        }
    }

    public function test_budget_block_consumes_the_only_acknowledgement_attempt_without_removing_registration(): void
    {
        [$checkout] = $this->checkout();
        config(['mail_limits.mail_per_minute' => 1]);
        Context::addHidden('api_mail', true);
        resolve(MailSafetyLimits::class)->reserveMail();
        $checkout->user->notifyNow(new CheckoutCreated($checkout));
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $this->assertCount(0, $transport->messages());
        $this->assertSame(1, $checkout->registrations()->count());
        $this->travel(61)->seconds();
        $checkout->user->notifyNow(new CheckoutCreated($checkout));
        $this->assertCount(0, $transport->messages());
    }

    public function test_actual_notification_transports_only_one_acknowledgement_for_the_same_event(): void
    {
        [$checkout] = $this->checkout();
        $checkout->user->notifyNow(new CheckoutCreated($checkout));
        $checkout->user->notifyNow(new CheckoutCreated($checkout));

        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $this->assertCount(1, $transport->messages());
    }

    public function test_deduplication_is_independent_of_checkout_and_recipient_casing(): void
    {
        [$checkout, $first] = $this->checkout();
        $this->assertTrue((new CheckoutCreated($checkout))->shouldSend($checkout->user, 'mail'));

        $other = $checkout->replicate();
        $other->token = 'another-checkout';
        $other->save();
        $other->registrations()->create(['user_id' => $checkout->user_id, 'product_id' => $first->id]);
        $checkout->user->update(['email' => strtoupper($checkout->user->email)]);
        $this->assertFalse((new CheckoutCreated($other))->shouldSend($other->user, 'mail'));
    }

    public function test_unavailable_deduplication_storage_blocks_without_deleting_registration(): void
    {
        [$checkout] = $this->checkout();
        DB::statement('ALTER TABLE registration_acknowledgements RENAME TO unavailable_acknowledgements');

        $this->assertFalse((new CheckoutCreated($checkout))->shouldSend($checkout->user, 'mail'));
        $this->assertSame(1, $checkout->registrations()->count());
    }

    /** @return array{Checkout, Product, Product} */
    private function checkout(): array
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
