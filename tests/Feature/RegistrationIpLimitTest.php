<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RegistrationIpLimitTest extends TestCase
{
    public function test_sixteenth_request_bans_only_registration_for_fifteen_minutes(): void
    {
        $this->freezeTime();
        for ($i = 0; $i < 15; $i++) {
            $this->postJson('/api/v1/registration')->assertUnauthorized();
        }

        $this->postJson('/api/v1/registration')->assertTooManyRequests()->assertHeader('Retry-After', '900');
        $this->travel(60)->seconds();
        $this->postJson('/api/v1/registration')->assertTooManyRequests()->assertHeader('Retry-After', '840');
        $this->postJson('/api/v1/login')->assertForbidden();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.2'])
            ->postJson('/api/v1/registration')->assertUnauthorized();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);
        $this->travel(839)->seconds();
        $this->postJson('/api/v1/registration')->assertTooManyRequests()->assertHeader('Retry-After', '1');
        $this->travel(1)->seconds();
        $this->postJson('/api/v1/registration')->assertUnauthorized();
    }

    public function test_request_window_resets_after_one_minute_without_a_ban(): void
    {
        $this->freezeTime();
        for ($i = 0; $i < 15; $i++) {
            $this->postJson('/api/v1/registration')->assertUnauthorized();
        }
        $this->travel(60)->seconds();
        $this->postJson('/api/v1/registration')->assertUnauthorized();
    }

    public function test_limit_storage_failure_rejects_registration_without_writing_business_data(): void
    {
        Schema::connection('landlord')->drop('mail_safety_counters');
        $this->postJson('/api/v1/registration')->assertServiceUnavailable();
        $this->assertDatabaseCount('checkouts', 0);
    }
}
