<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

test('web registration screen is disabled', function (): void {
    $response = $this->get('/register');

    $response->assertNotFound();
    $this->assertGuest();
});

test('web registration cannot create or authenticate users', function (): void {
    $response = $this->post('/register', [
        'name' => 'Test User',
        'last_name' => 'Apellido',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertNotFound();
    $this->assertGuest();
    expect(User::query()->where('email', 'test@example.com')->exists())->toBeFalse();
});
