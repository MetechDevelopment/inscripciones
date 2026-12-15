<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_registration_screen_is_disabled(): void
    {
        $response = $this->get('/register');

        $response->assertNotFound();
        $this->assertGuest();
    }

    public function test_web_registration_cannot_create_or_authenticate_users(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'last_name' => 'Apellido',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertNotFound();
        $this->assertGuest();
        $this->assertFalse(User::query()->where('email', 'test@example.com')->exists());
    }
}
