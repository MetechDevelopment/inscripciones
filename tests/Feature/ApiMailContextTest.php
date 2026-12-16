<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\MailSafetyCounter;
use Illuminate\Http\Response;
use Illuminate\Mail\Message;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Assert;
use Spatie\Multitenancy\Actions\MakeTenantCurrentAction;
use Spatie\Multitenancy\Models\Tenant;
use Tests\TestCase;

pest()->extend(TestCase::class);

beforeEach(function (): void {

    config(['queue.default' => 'database', 'queue.connections.database.connection' => 'tenant']);
    Tenant::current()->save();
    resolve(MakeTenantCurrentAction::class)->execute(Tenant::current());

    $enqueue = static function (): Response {
        Queue::push(static function (): void {
            Mail::raw('Queued mail', static function (Message $message): void {
                $message->to('recipient@example.test');
            });
        });

        return response()->noContent();
    };

    Route::middleware('api')->post('/test/api-mail', $enqueue);
    Route::middleware('web')->post('/test/admin-mail', $enqueue);
    Route::middleware('api')->post('/test/api-error', static function (): never {
        throw ValidationException::withMessages(['email' => 'Invalid test request.']);
    });
});

test('api origin survives queue and does not leak to the next admin job', function (): void {
    config(['mail_limits.mail_per_minute' => 1]);
    $this->postJson('/test/api-mail', ['api_mail' => false])->assertNoContent();
    $this->postJson('/test/api-mail')->assertNoContent();
    expect(Context::hasHidden('api_mail'))->toBeFalse();
    $this->post('/test/admin-mail')->assertNoContent();
    expect(MailSafetyCounter::query()->count())->toBe(0)
        ->and(Queue::size())->toBe(3);

    $worker = resolve('queue.worker');
    for ($i = 0; $i < 3; $i++) {
        $worker->runNextJob('database', 'default', new WorkerOptions);
    }

    $transport = Mail::mailer('array')->getSymfonyTransport();
    Assert::assertInstanceOf(ArrayTransport::class, $transport);
    expect($transport->messages())->toHaveCount(2)
        ->and(MailSafetyCounter::query()->findOrFail('mail-hour')->hits)->toBe(1)
        ->and(Context::hasHidden('api_mail'))->toBeFalse()
        ->and(Queue::size())->toBe(0);
    $this->assertDatabaseCount('failed_jobs', 0);
});

test('failed api request does not mark later admin mail as api mail', function (): void {
    $this->postJson('/test/api-error')->assertUnprocessable();
    expect(Context::hasHidden('api_mail'))->toBeFalse();
    $this->post('/test/admin-mail')->assertNoContent();
    $worker = resolve('queue.worker');
    $worker->runNextJob('database', 'default', new WorkerOptions);

    $transport = Mail::mailer('array')->getSymfonyTransport();
    Assert::assertInstanceOf(ArrayTransport::class, $transport);
    expect($transport->messages())->toHaveCount(1)
        ->and(MailSafetyCounter::query()->count())->toBe(0);
    $this->assertDatabaseCount('failed_jobs', 0);
});
