<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

test('confirm password screen can be rendered', function (): void {
    $user = User::factory()->create(['role' => 'admin']);

    $response = $this->actingAsWebUser($user)->get('/password/confirm');

    $response->assertOk();
});

test('password can be confirmed', function (): void {
    $user = User::factory()->create(['role' => 'admin']);

    $response = $this->actingAsWebUser($user)->post('/password/confirm', [
        'password' => 'password',
    ]);

    $response->assertRedirect();
    $response->assertSessionHasNoErrors();
});

test('password is not confirmed with invalid password', function (): void {
    $user = User::factory()->create(['role' => 'admin']);

    $response = $this->actingAsWebUser($user)->post('/password/confirm', [
        'password' => 'wrong-password',
    ]);

    $response->assertSessionHasErrors();
});
