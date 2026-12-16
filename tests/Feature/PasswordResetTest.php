<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(DatabaseTransactions::class);

test('recovery routes are removed and cannot send notifications', function (): void {
    Notification::fake();
    $user = User::factory()->create(['role' => 'admin']);
    $originalHash = $user->password;

    foreach (['/password/reset', '/password/reset/old-token', '/forgot-password', '/reset-password/old-token'] as $url) {
        $this->get($url)->assertNotFound();
    }
    foreach (['/password/email', '/password/reset', '/forgot-password', '/reset-password'] as $url) {
        $this->post($url, [
            'email' => $user->email,
            'password' => 'replacement-password',
            'password_confirmation' => 'replacement-password',
            'token' => 'old-token',
        ])->assertNotFound();
    }

    foreach (['password.request', 'password.email', 'password.reset', 'password.update'] as $route) {
        expect(Route::has($route))->toBeFalse();
    }
    expect($user->fresh()->password)->toBe($originalHash);
    Notification::assertNothingSent();
});

test('an existing valid reset token cannot change a password', function (): void {
    Notification::fake();
    $user = User::factory()->create(['role' => 'superadmin']);
    $originalHash = $user->password;
    $token = Password::createToken($user);

    foreach (['/password/reset', '/reset-password'] as $url) {
        $this->post($url, [
            'token' => $token,
            'email' => $user->email,
            'password' => 'replacement-password',
            'password_confirmation' => 'replacement-password',
        ])->assertNotFound();
    }

    expect($user->fresh()->password)->toBe($originalHash);
    Notification::assertNothingSent();
});

test('preuser routes are removed and cannot modify an account', function (): void {
    $user = User::factory()->create(['role' => 'superadmin']);
    $original = $user->fresh()->getAttributes();

    $this->get('/preusers/'.$user->id.'/123')->assertNotFound();
    $this->post('/preusers/'.$user->id, [
        'name' => 'Injected',
        'last_name' => 'Replacement',
        'email' => $user->email,
        'password' => 'replacement-password',
        'password_confirmation' => 'replacement-password',
        'advertising' => false,
    ])->assertNotFound();

    expect($user->fresh()->getAttributes())->toBe($original);
});

test('login and confirmation do not offer password recovery', function (): void {
    $this->get('/login')->assertOk()->assertDontSee('/password/reset')->assertDontSee('/forgot-password');

    $this->actingAsWebUser(User::factory()->create(['role' => 'admin']))->get('/password/confirm')
        ->assertOk()->assertDontSee('/password/reset')->assertDontSee('/forgot-password');
});
