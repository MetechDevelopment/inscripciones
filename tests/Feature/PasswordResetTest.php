<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use DatabaseTransactions;

    public function test_recovery_routes_are_removed_and_cannot_send_notifications(): void
    {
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
            $this->assertFalse(Route::has($route));
        }
        $this->assertSame($originalHash, $user->fresh()->password);
        Notification::assertNothingSent();
    }

    public function test_an_existing_valid_reset_token_cannot_change_a_password(): void
    {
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

        $this->assertSame($originalHash, $user->fresh()->password);
        Notification::assertNothingSent();
    }

    public function test_preuser_routes_are_removed_and_cannot_modify_an_account(): void
    {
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

        $this->assertSame($original, $user->fresh()->getAttributes());
    }

    public function test_login_and_confirmation_do_not_offer_password_recovery(): void
    {
        $this->get('/login')->assertOk()->assertDontSee('/password/reset')->assertDontSee('/forgot-password');

        $this->actingAsWebUser(User::factory()->create(['role' => 'admin']))->get('/password/confirm')
            ->assertOk()->assertDontSee('/password/reset')->assertDontSee('/forgot-password');
    }
}
