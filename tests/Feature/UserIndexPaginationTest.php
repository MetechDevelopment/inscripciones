<?php

namespace Tests\Feature;

use App\Livewire\Users\Table as UsersTable;
use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class UserIndexPaginationTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_index_is_paginated_and_keeps_role_filter(): void
    {
        $admin = $this->createAdminWithDomainContext();

        User::factory()->count(130)->create([
            'role' => 'customer',
        ]);

        $oldestCustomer = User::query()->where('role', 'customer')->oldest('id')->firstOrFail();

        $response = $this
            ->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->get(route('users.index', ['role' => 'customer']));

        $response->assertOk();
        $response->assertSee('Usuarios');
        $response->assertSeeHtml('wire:model.live.debounce.300ms="search"');
        $response->assertViewHas('role', 'customer');
        $response->assertDontSee($oldestCustomer->email);

        $table = Livewire::test(UsersTable::class, ['role' => 'customer']);
        $table->assertViewHas('users', fn ($users): bool => $users->count() === 100 && $users->total() === 130);
        $table->call('gotoPage', 2)
            ->assertSet('role', 'customer')
            ->assertSee($oldestCustomer->email)
            ->assertViewHas('users', fn ($users): bool => $users->count() === 30
                && $users->every(fn ($user): bool => $user->role === 'customer'));
    }

    public function test_users_index_validates_role_parameter(): void
    {
        $admin = $this->createAdminWithDomainContext();

        $response = $this
            ->actingAsWebUser($admin)
            ->withServerVariables(['HTTP_HOST' => 'inscripciones.expansion.com.test'])
            ->from('/users')
            ->get('/users?role=invalid');

        $response->assertFound();
        $response->assertSessionHasErrors('role');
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
