<?php

namespace Tests\Feature;

use App\Mail;
use App\Models\Checkout;
use App\Models\Invoice;
use App\Models\Registration;
use App\Models\User;
use App\Notifications\CheckoutAccepted;
use App\Notifications\CheckoutCancelled;
use App\Notifications\CheckoutClaim;
use App\Notifications\CheckoutCreated;
use App\Notifications\CheckoutDenied;
use App\Notifications\CheckoutPaid;
use App\Notifications\CheckoutPending;
use App\Notifications\InvoiceCreated;
use App\Notifications\RegistrationAsigned;
use App\Notifications\RegistrationDenied;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MailQueueAttemptsTest extends TestCase
{
    public function test_each_mail_notification_queues_a_single_attempt(): void
    {
        Queue::fake();
        $recipient = new User;
        $checkout = new Checkout;
        $registration = new Registration;
        $notifications = [
            new CheckoutAccepted($checkout),
            new CheckoutCancelled($checkout),
            new CheckoutClaim($checkout),
            new CheckoutCreated($checkout),
            new CheckoutDenied($checkout),
            new CheckoutPaid($checkout),
            new CheckoutPending($checkout),
            new InvoiceCreated(new Invoice),
            new RegistrationAsigned($registration),
            new RegistrationDenied($registration),
        ];

        foreach ($notifications as $notification) {
            $recipient->notify($notification);
            Queue::assertPushed(SendQueuedNotifications::class, fn ($job): bool => $notification::class === $job->notification::class && $job->tries === 1);
        }
    }

    public function test_directly_queued_mailables_have_one_attempt(): void
    {
        Queue::fake();
        foreach ([new Mail\CheckoutAccepted(new Checkout), new Mail\CheckoutClaim(new Checkout)] as $mailable) {
            \Illuminate\Support\Facades\Mail::to('test@example.com')->queue($mailable);
            Queue::assertPushed(SendQueuedMailable::class, fn ($job): bool => $mailable::class === $job->mailable::class && $job->tries === 1);
        }
    }

    public function test_manual_resends_queue_fresh_single_attempt_jobs(): void
    {
        Queue::fake();
        $checkout = new Checkout(['status' => 'paid']);
        $checkout->setRelation('user', new User);
        $checkout->resendLastEmail();
        $checkout->resendLastEmail();

        $jobs = Queue::pushed(SendQueuedNotifications::class);
        $this->assertCount(2, $jobs);
        foreach ($jobs as $job) {
            $this->assertInstanceOf(CheckoutPaid::class, $job->notification);
            $this->assertSame(1, $job->tries);
        }
    }
}
