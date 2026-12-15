<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\MailSafetyCounter;
use App\Models\Product;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Message;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Spatie\Multitenancy\Models\Tenant;
use Tests\TestCase;

class MailTransportLimitsTest extends TestCase
{
    public function test_transport_budget_is_shared_between_tenants_and_mailers(): void
    {
        Context::addHidden('api_mail', true);
        config(['mail_limits.mail_per_minute' => 1, 'mail.mailers.other' => ['transport' => 'array']]);
        Mail::raw('First', fn (Message $message) => $message->to('one@example.test'));
        $tenant = clone Tenant::current();
        $tenant->id = 8;

        $this->app->instance('currentTenant', $tenant);
        Mail::mailer('other')->raw('Second', fn (Message $message) => $message->to('two@example.test'));

        $transport = Mail::mailer('array')->getSymfonyTransport();
        $otherTransport = Mail::mailer('other')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $this->assertInstanceOf(ArrayTransport::class, $otherTransport);
        $this->assertCount(1, $transport->messages());
        $this->assertCount(0, $otherTransport->messages());
        $this->assertSame(1, MailSafetyCounter::query()->findOrFail('mail-hour')->hits);
    }

    public function test_cancellation_for_ended_products_does_not_consume_mail_capacity(): void
    {
        Context::addHidden('api_mail', true);
        $product = Product::query()->forceCreate([
            'product_id' => 'ended-product', 'name' => 'Ended', 'price' => 0,
            'start_date' => now()->subDays(2), 'end_date' => now()->subDay(),
        ]);

        Mail::send(['raw' => 'Ended'], ['product' => $product], fn (Message $message) => $message->to('one@example.test'));
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $this->assertCount(0, $transport->messages());
        $this->assertSame(0, MailSafetyCounter::query()->count());
    }

    public function test_storage_failure_cancels_ordinary_mail_without_throwing(): void
    {
        Context::addHidden('api_mail', true);
        Schema::connection('landlord')->drop('mail_safety_counters');
        Mail::raw('Blocked', fn (Message $message) => $message->to('one@example.test'));
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $this->assertCount(0, $transport->messages());
    }

    public function test_non_api_mail_does_not_need_the_api_budget_storage(): void
    {
        Schema::connection('landlord')->drop('mail_safety_counters');
        Mail::raw('Admin mail', fn (Message $message) => $message->to('one@example.test'));
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $this->assertCount(1, $transport->messages());
    }

    public function test_transport_failure_does_not_refund_reserved_capacity(): void
    {
        Context::addHidden('api_mail', true);
        Event::listen(MessageSending::class, function (): void {
            throw new RuntimeException('Simulated transport failure');
        });

        try {
            Mail::raw('Failed', fn (Message $message) => $message->to('one@example.test'));
            $this->fail('Expected simulated failure.');
        } catch (RuntimeException $runtimeException) {
            $this->assertSame('Simulated transport failure', $runtimeException->getMessage());
        }

        $this->assertSame(1, MailSafetyCounter::query()->findOrFail('mail-minute')->hits);
        $this->assertSame(1, MailSafetyCounter::query()->findOrFail('mail-hour')->hits);
    }
}
