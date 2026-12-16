<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

pest()->extend(TestCase::class);

test('sixteenth request bans only registration for fifteen minutes', function (): void {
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
});

test('request window resets after one minute without a ban', function (): void {
    $this->freezeTime();
    for ($i = 0; $i < 15; $i++) {
        $this->postJson('/api/v1/registration')->assertUnauthorized();
    }
    $this->travel(60)->seconds();
    $this->postJson('/api/v1/registration')->assertUnauthorized();
});

test('limit storage failure rejects registration without writing business data', function (): void {
    Schema::connection('landlord')->drop('mail_safety_counters');
    $this->postJson('/api/v1/registration')->assertServiceUnavailable();
    $this->assertDatabaseCount('checkouts', 0);
});
