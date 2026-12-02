<?php

namespace Tests\Feature;

use App\Models\User;
use App\Providers\RouteServiceProvider;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PublicRegistrationSecurityTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * @dataProvider existingAccounts
     */
    public function test_api_registration_preserves_existing_account_credentials(string $role, ?string $password): void
    {
        $user = User::factory()->create([
            'last_name' => 'Existing',
            'role' => $role,
            'password' => $password === null ? null : Hash::make($password),
        ]);
        $originalHash = $user->password;

        $this->postJson('/api/v1/register', array_merge($this->registrationData(), [
            'email' => $user->email,
            'password' => 'replacement-password',
            'role' => 'admin',
        ]))->assertOk()->assertExactJson(['id' => $user->id]);

        $user->refresh();
        $this->assertSame($originalHash, $user->password);
        $this->assertSame($role, $user->role);
        $this->assertSame(1, User::where('email', $user->email)->count());
    }

    public static function existingAccounts(): array
    {
        return [
            'customer' => ['customer', 'original-password'],
            'administrator' => ['admin', 'original-password'],
            'superadministrator' => ['superadmin', 'original-password'],
            'customer without password' => ['customer', null],
        ];
    }

    /**
     * @dataProvider publicRoles
     */
    public function test_api_registration_creates_only_customers(?string $role): void
    {
        $data = $this->registrationData();
        if ($role !== null) {
            $data['role'] = $role;
        }

        $response = $this->postJson('/api/v1/register', $data)->assertOk();

        $user = User::where('email', $data['email'])->firstOrFail();
        $response->assertExactJson(['id' => $user->id]);
        $this->assertSame('customer', $user->role);
        $this->assertTrue(Hash::check($data['password'], $user->password));
    }

    /**
     * @dataProvider publicRoles
     */
    public function test_web_registration_creates_only_customers(?string $role): void
    {
        $data = $this->registrationData();
        if ($role !== null) {
            $data['role'] = $role;
        }

        $this->post('/register', $data)
            ->assertSessionHasNoErrors()
            ->assertRedirect(RouteServiceProvider::HOME);

        $user = User::where('email', $data['email'])->firstOrFail();
        $this->assertSame('customer', $user->role);
        $this->assertTrue(Hash::check($data['password'], $user->password));
        $this->assertAuthenticatedAs($user);
    }

    public static function publicRoles(): array
    {
        return [
            'no role supplied' => [null],
            'customer' => ['customer'],
            'administrator' => ['admin'],
            'superadministrator' => ['superadmin'],
        ];
    }

    private function registrationData(): array
    {
        return [
            'name' => 'Test',
            'last_name' => 'Registration',
            'email' => 'registration-security@example.test',
            'password' => 'new-account-password',
            'password_confirmation' => 'new-account-password',
            'tax_id' => null,
            'phone' => null,
            'company' => null,
            'position' => null,
            'advertising' => false,
        ];
    }
}
