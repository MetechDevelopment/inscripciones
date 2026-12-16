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
use PHPUnit\Framework\Assert;
use RuntimeException;
use Spatie\Multitenancy\Models\Tenant;
use Tests\TestCase;

pest()->extend(TestCase::class);

test('transport budget is shared between tenants and mailers', function (): void {
    Context::addHidden('api_mail', true);
    config(['mail_limits.mail_per_minute' => 1, 'mail.mailers.other' => ['transport' => 'array']]);
    Mail::raw('First', fn (Message $message) => $message->to('one@example.test'));
    $tenant = clone Tenant::current();
    $tenant->id = 8;

    $this->app->instance('currentTenant', $tenant);
    Mail::mailer('other')->raw('Second', fn (Message $message) => $message->to('two@example.test'));

    $transport = Mail::mailer('array')->getSymfonyTransport();
    $otherTransport = Mail::mailer('other')->getSymfonyTransport();
    Assert::assertInstanceOf(ArrayTransport::class, $transport);
    Assert::assertInstanceOf(ArrayTransport::class, $otherTransport);
    expect($transport->messages())->toHaveCount(1)
        ->and($otherTransport->messages())->toBeEmpty()
        ->and(MailSafetyCounter::query()->findOrFail('mail-hour')->hits)->toBe(1);
});

test('cancellation for ended products does not consume mail capacity', function (): void {
    Context::addHidden('api_mail', true);
    $product = Product::query()->forceCreate([
        'product_id' => 'ended-product', 'name' => 'Ended', 'price' => 0,
        'start_date' => now()->subDays(2), 'end_date' => now()->subDay(),
    ]);

    Mail::send(['raw' => 'Ended'], ['product' => $product], fn (Message $message) => $message->to('one@example.test'));
    $transport = Mail::mailer('array')->getSymfonyTransport();
    Assert::assertInstanceOf(ArrayTransport::class, $transport);
    expect($transport->messages())->toBeEmpty()
        ->and(MailSafetyCounter::query()->count())->toBe(0);
});

test('storage failure cancels ordinary mail without throwing', function (): void {
    Context::addHidden('api_mail', true);
    Schema::connection('landlord')->drop('mail_safety_counters');
    Mail::raw('Blocked', fn (Message $message) => $message->to('one@example.test'));
    $transport = Mail::mailer('array')->getSymfonyTransport();
    Assert::assertInstanceOf(ArrayTransport::class, $transport);
    expect($transport->messages())->toBeEmpty();
});

test('non api mail does not need the api budget storage', function (): void {
    Schema::connection('landlord')->drop('mail_safety_counters');
    Mail::raw('Admin mail', fn (Message $message) => $message->to('one@example.test'));
    $transport = Mail::mailer('array')->getSymfonyTransport();
    Assert::assertInstanceOf(ArrayTransport::class, $transport);
    expect($transport->messages())->toHaveCount(1);
});

test('transport failure does not refund reserved capacity', function (): void {
    Context::addHidden('api_mail', true);
    Event::listen(MessageSending::class, function (): void {
        throw new RuntimeException('Simulated transport failure');
    });
    expect(function (): void {
        Mail::raw('Failed', fn (Message $message) => $message->to('one@example.test'));
        $this->fail('Expected simulated failure.');
    })->toThrow(RuntimeException::class, 'Simulated transport failure')
        ->and(MailSafetyCounter::query()->findOrFail('mail-minute')->hits)->toBe(1)
        ->and(MailSafetyCounter::query()->findOrFail('mail-hour')->hits)->toBe(1);
});
