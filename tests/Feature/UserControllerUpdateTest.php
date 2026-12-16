<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

abstract class UserControllerUpdateTest extends TestCase
{
    use RefreshDatabase;

    protected function createAdminWithDomainContext(): User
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

pest()->extend(UserControllerUpdateTest::class);

test('update ignores customer password and deduplicates user data', function (): void {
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

    expect($user->email)->toBe('updated@example.com')
        ->and($user->data)->toBe(['A', 'B'])
        ->and(Hash::check('old-password', $user->password))->toBeTrue()
        ->and(Hash::check('new-password', $user->password))->toBeFalse();
});

test('update preserves password when not sent and merges data', function (): void {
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

    expect($user->password)->toBe($originalPassword)
        ->and($user->data)->toBe(['vip', 'newsletter', 'speaker']);
});
