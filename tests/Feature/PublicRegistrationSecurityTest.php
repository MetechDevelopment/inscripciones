<?php

namespace Tests\Feature;

use App\Models\User;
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

    public function test_api_registration_returns_the_staff_id_without_changing_the_account(): void
    {
        $user = User::factory()->create([
            'role' => 'staff',
            'advertising' => true,
            'data' => ['department' => 'original'],
        ])->refresh();
        $original = $user->getAttributes();
        $data = array_merge($this->registrationData(), [
            'email' => $user->email,
            'tax_id' => 'abc123',
            'phone' => '123456789',
            'company' => 'Replacement company',
            'position' => 'Replacement position',
            'data' => ['department' => 'replacement'],
        ]);
        unset($data['advertising']);

        $this->postJson('/api/v1/register', $data)->assertOk()->assertExactJson(['id' => $user->id]);

        $this->assertSame($original, $user->fresh()->getAttributes());
    }

    public function test_api_registration_still_updates_allowed_fields_for_existing_customers(): void
    {
        $user = User::factory()->create([
            'role' => 'customer',
            'phone' => '123456789',
            'advertising' => true,
            'data' => ['original'],
        ]);

        $this->postJson('/api/v1/register', array_merge($this->registrationData(), [
            'email' => $user->email,
            'tax_id' => 'abc123',
            'phone' => '987654321',
            'data' => ['new'],
        ]))->assertOk()->assertExactJson(['id' => $user->id]);

        $user->refresh();
        $this->assertSame('ABC123', $user->tax_id);
        $this->assertSame('123456789', $user->phone);
        $this->assertFalse($user->advertising);
        $this->assertSame(['original', 'new'], $user->data);
    }

    public static function existingAccounts(): array
    {
        return [
            'customer' => ['customer', 'original-password'],
            'administrator' => ['admin', 'original-password'],
            'superadministrator' => ['superadmin', 'original-password'],
            'financial' => ['financial', 'original-password'],
            'staff' => ['staff', 'original-password'],
            'customer without password' => ['customer', null],
        ];
    }

    /**
     * @dataProvider publicRoles
     */
    public function test_api_registration_creates_only_customers(mixed $role): void
    {
        $data = $this->registrationData();
        if ($role !== null) {
            $data['role'] = $role;
        }

        $response = $this->postJson('/api/v1/register', $data)->assertOk();

        $user = User::where('email', $data['email'])->firstOrFail();
        $response->assertExactJson(['id' => $user->id]);
        $this->assertSame('customer', $user->role);
        $this->assertNull($user->password);
    }

    public function test_api_registration_does_not_require_a_password(): void
    {
        $data = $this->registrationData();
        unset($data['password'], $data['password_confirmation']);

        $response = $this->postJson('/api/v1/register', $data)->assertOk();

        $user = User::where('email', $data['email'])->firstOrFail();
        $response->assertExactJson(['id' => $user->id]);
        $this->assertSame('customer', $user->role);
        $this->assertNull($user->password);
    }

    public function test_web_registration_is_disabled(): void
    {
        $data = $this->registrationData();

        $this->get('/register')->assertNotFound();
        $this->post('/register', $data)->assertNotFound();

        $this->assertFalse(User::where('email', $data['email'])->exists());
        $this->assertGuest();
    }

    public static function publicRoles(): array
    {
        return [
            'no role supplied' => [null],
            'customer' => ['customer'],
            'administrator' => ['admin'],
            'superadministrator' => ['superadmin'],
            'financial' => ['financial'],
            'staff' => ['staff'],
            'unknown role' => ['owner'],
            'array role' => [['admin']],
            'numeric role' => [1],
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
