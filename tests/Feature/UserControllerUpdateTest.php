<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserControllerUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_update_ignores_customer_password_and_deduplicates_user_data(): void
    {
        $admin = $this->createAdminWithDomainContext();

        $user = User::factory()->create([
            'role' => 'customer',
            'password' => Hash::make('old-password'),
            'data' => null,
        ]);

        $response = $this
            ->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->put(route('users.update', ['user' => $user]), [
                'name' => 'Nombre Nuevo',
                'last_name' => 'Apellidos',
                'email' => 'updated@example.com',
                'role' => 'customer',
                'tax_id' => '12345678A',
                'phone' => '999999999',
                'company' => 'UE',
                'position' => 'Manager',
                'password' => 'new-password',
                'data' => ['A', 'B', 'A'],
            ]);

        $response->assertRedirect(route('users.show', ['user' => $user]));

        $user->refresh();

        $this->assertSame('updated@example.com', $user->email);
        $this->assertSame(['A', 'B'], $user->data);
        $this->assertTrue(Hash::check('old-password', $user->password));
        $this->assertFalse(Hash::check('new-password', $user->password));
    }

    public function test_update_preserves_password_when_not_sent_and_merges_data(): void
    {
        $admin = $this->createAdminWithDomainContext();

        $user = User::factory()->create([
            'role' => 'customer',
            'password' => Hash::make('initial-password'),
            'data' => ['vip', 'newsletter'],
        ]);

        $originalPassword = $user->password;

        $response = $this
            ->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->put(route('users.update', ['user' => $user]), [
                'name' => $user->name,
                'last_name' => $user->last_name,
                'email' => $user->email,
                'role' => 'customer',
                'tax_id' => $user->tax_id,
                'phone' => $user->phone,
                'company' => $user->company,
                'position' => $user->position,
                'data' => ['newsletter', 'speaker'],
            ]);

        $response->assertRedirect(route('users.show', ['user' => $user]));

        $user->refresh();

        $this->assertSame($originalPassword, $user->password);
        $this->assertSame(['vip', 'newsletter', 'speaker'], $user->data);
    }

    private function createAdminWithDomainContext(): User
    {
        $client = Client::query()->create([
            'name' => 'Unidad Editorial',
            'slug' => 'unidadeditorial',
        ]);

        $now = now();

        DB::table('partners')->insert([
            'name' => 'Expansion',
            'image' => 'logo.svg',
            'merchant_code' => '999008881',
            'merchant_key' => 'testkey',
            'corporation' => 'UE',
            'legal' => 'Legal text',
            'slug' => 'expansion',
            'privacy' => 'Privacy text',
            'legal_name' => 'Unidad Editorial SA',
            'bank_name' => 'Bank',
            'bank_account' => '12345678',
            'iban' => 'ES7620770024003102575766',
            'bic' => 'CAHMESMMXXX',
            'cookies' => null,
            'client_id' => $client->id,
            'url' => 'expansion.com.test',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $admin = User::factory()->create([
            'role' => 'admin',
        ]);

        return User::query()->findOrFail($admin->id);
    }
}
