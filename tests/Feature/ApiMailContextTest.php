<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\MailSafetyCounter;
use Illuminate\Http\Response;
use Illuminate\Mail\Message;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Queue\Worker;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Spatie\Multitenancy\Actions\MakeTenantCurrentAction;
use Spatie\Multitenancy\Models\Tenant;
use Tests\TestCase;

class ApiMailContextTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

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
    }

    public function test_api_origin_survives_queue_and_does_not_leak_to_the_next_admin_job(): void
    {
        config(['mail_limits.mail_per_minute' => 1]);
        $this->postJson('/test/api-mail', ['api_mail' => false])->assertNoContent();
        $this->postJson('/test/api-mail')->assertNoContent();
        $this->assertFalse(Context::hasHidden('api_mail'));
        $this->post('/test/admin-mail')->assertNoContent();
        $this->assertSame(0, MailSafetyCounter::query()->count());
        $this->assertSame(3, Queue::size());

        $worker = resolve('queue.worker');
        $this->assertInstanceOf(Worker::class, $worker);
        for ($i = 0; $i < 3; $i++) {
            $worker->runNextJob('database', 'default', new WorkerOptions);
        }

        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $this->assertCount(2, $transport->messages());
        $this->assertSame(1, MailSafetyCounter::query()->findOrFail('mail-hour')->hits);
        $this->assertFalse(Context::hasHidden('api_mail'));
        $this->assertSame(0, Queue::size());
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    public function test_failed_api_request_does_not_mark_later_admin_mail_as_api_mail(): void
    {
        $this->postJson('/test/api-error')->assertUnprocessable();
        $this->assertFalse(Context::hasHidden('api_mail'));
        $this->post('/test/admin-mail')->assertNoContent();
        $worker = resolve('queue.worker');
        $this->assertInstanceOf(Worker::class, $worker);
        $worker->runNextJob('database', 'default', new WorkerOptions);

        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $this->assertCount(1, $transport->messages());
        $this->assertSame(0, MailSafetyCounter::query()->count());
        $this->assertDatabaseCount('failed_jobs', 0);
    }
}
