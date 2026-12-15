<?php

namespace Tests\Feature;

use App\Http\Middleware\Admin;
use App\Livewire\Users\Table;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class PasswordManagementSecurityTest extends TestCase
{
    use DatabaseTransactions;

    public function test_financial_can_list_view_and_edit_only_customers_without_password_fields(): void
    {
        $financial = $this->account('financial');
        $customer = $this->account('customer');
        $internal = $this->account('admin');
        $originalHash = $customer->password;

        $this->actingAsWebUser($financial)->get('/users?role=admin')->assertOk()
            ->assertSee($customer->email)
            ->assertDontSee($internal->email);
        Livewire::test(Table::class, ['role' => 'admin'])
            ->assertViewHas('users', fn ($users): bool => $users->contains('id', $customer->id)
                && ! $users->contains('id', $internal->id)
                && $users->every(fn ($user): bool => $user->role === 'customer'));
        $this->get('/users/'.$customer->id)->assertOk();
        $response = $this->get('/users/'.$customer->id.'/edit')->assertOk();
        $this->assertNoPasswordInputs($response->getContent());
        $this->assertStringNotContainsString('name="role"', $response->getContent());
        $this->assertStringNotContainsString('deleteModal', $response->getContent());

        $this->put('/users/'.$customer->id, $this->profile($customer))
            ->assertSessionHasNoErrors()->assertRedirect('/users/'.$customer->id);

        $customer->refresh();
        $this->assertSame('Edited', $customer->name);
        $this->assertSame('customer', $customer->role);
        $this->assertSame($originalHash, $customer->password);
    }

    #[DataProvider('customerMetadata')]
    public function test_financial_customer_edit_persists_profile_and_merges_metadata(?array $stored, array $expected): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'data' => $stored]);
        $profile = [
            'name' => 'Edited',
            'last_name' => 'Customer',
            'email' => 'edited-customer@example.test',
            'tax_id' => 'TAX123',
            'phone' => '555123456',
            'company' => 'Edited Company',
            'position' => 'Editor',
        ];

        $this->actingAsWebUser($this->account('financial'))->put('/users/'.$customer->id, $profile + [
            'data' => ['tier' => 'new', ['event' => 'repeat'], ['event' => 'added']],
        ])->assertSessionHasNoErrors()->assertRedirect('/users/'.$customer->id);

        $customer->refresh();
        $this->assertSame($profile, $customer->only(array_keys($profile)));
        $this->assertSame($expected, $customer->data);
    }

    public static function customerMetadata(): array
    {
        return [
            'null metadata' => [null, ['tier' => 'new', ['event' => 'repeat'], ['event' => 'added']]],
            'populated metadata' => [
                ['source' => 'existing', 'tier' => 'old', ['event' => 'repeat']],
                ['source' => 'existing', 'tier' => 'new', ['event' => 'repeat'], 2 => ['event' => 'added']],
            ],
        ];
    }

    public function test_financial_cannot_inject_role_or_password_when_editing_a_customer(): void
    {
        $customer = $this->account('customer');
        $originalHash = $customer->password;

        $this->actingAsWebUser($this->account('financial'))->put('/users/'.$customer->id, array_merge($this->profile($customer), [
            'role' => 'superadmin',
            'password' => 'replacement-password',
            'password_confirmation' => 'replacement-password',
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $customer->refresh();
        $this->assertSame('Edited', $customer->name);
        $this->assertSame('customer', $customer->role);
        $this->assertSame($originalHash, $customer->password);
    }

    #[DataProvider('internalRoles')]
    public function test_financial_cannot_read_or_modify_internal_accounts(string $role): void
    {
        $target = $this->account($role);
        $original = $target->fresh()->getAttributes();
        $token = $target->createToken('existing');

        $this->actingAsWebUser($this->account('financial'));
        $this->get('/users/'.$target->id)->assertForbidden();
        $this->get('/users/'.$target->id.'/edit')->assertForbidden();
        $this->put('/users/'.$target->id, $this->profile($target))->assertForbidden();
        $this->post('/users/canapero/'.$target->id)->assertForbidden();
        $this->post('/tokens/'.$target->id, ['name' => 'injected'])->assertForbidden();
        $this->delete('/tokens/'.$target->id.'/'.$token->accessToken->id)->assertForbidden();

        $this->assertSame($original, $target->fresh()->getAttributes());
        $this->assertSame(1, $target->tokens()->count());
    }

    public function test_financial_cannot_create_or_delete_users(): void
    {
        $customer = $this->account('customer');

        $this->actingAsWebUser($this->account('financial'))->get('/users/create')->assertForbidden();
        $this->post('/users', $this->newAccount('customer'))->assertForbidden();
        $this->delete('/users/'.$customer->id)->assertForbidden();

        $this->assertNotNull($customer->fresh());
        $this->assertFalse(User::query()->where('email', 'new-internal@example.test')->exists());
    }

    public function test_superadmin_customer_forms_do_not_contain_password_inputs(): void
    {
        $customer = $this->account('customer');
        $originalHash = $customer->password;
        $this->actingAsWebUser($this->account('superadmin'));

        $this->assertNoPasswordInputs($this->get('/users/create')->assertOk()->getContent());
        $this->assertNoPasswordInputs($this->get('/users/'.$customer->id.'/edit')->assertOk()->getContent());
        $this->put('/users/'.$customer->id, array_merge($this->profile($customer), [
            'password' => 'ignored-password',
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame($originalHash, $customer->fresh()->password);
        $data = $this->newAccount('customer');
        $data['password'] = 'ignored-password';
        $this->post('/users', $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertNull(User::query()->where('email', $data['email'])->firstOrFail()->password);
    }

    #[DataProvider('internalRoles')]
    public function test_only_superadmin_can_change_another_internal_accounts_password(string $role): void
    {
        $target = $this->account($role);
        $oldRememberToken = $target->remember_token;
        $target->createToken('old-token');

        $this->actingAsWebUser($this->account('superadmin'))->put('/users/'.$target->id, array_merge($this->profile($target), [
            'password' => 'replacement-password',
            'password_confirmation' => 'replacement-password',
        ]))->assertSessionHasNoErrors()->assertRedirect('/users/'.$target->id);

        $target->refresh();
        $this->assertTrue(Hash::check('replacement-password', $target->password));
        $this->assertSame($role, $target->role);
        $this->assertNotSame($oldRememberToken, $target->remember_token);
        $this->assertSame(0, $target->tokens()->count());
    }

    public function test_admin_cannot_change_another_password_or_create_internal_credentials(): void
    {
        $target = $this->account('admin');
        $original = $target->fresh()->getAttributes();
        $this->actingAsWebUser($this->account('admin'));

        $response = $this->get('/users/'.$target->id.'/edit')->assertOk();
        $this->assertNoPasswordInputs($response->getContent());
        $this->put('/users/'.$target->id, array_merge($this->profile($target), [
            'password' => 'replacement-password',
            'password_confirmation' => 'replacement-password',
        ]))->assertForbidden();
        $this->post('/users', $this->newAccount('admin'))->assertForbidden();
        $this->post('/tokens/'.$target->id, ['name' => 'injected'])->assertForbidden();

        $this->assertSame($original, $target->fresh()->getAttributes());
        $this->assertFalse(User::query()->where('email', 'new-internal@example.test')->exists());
    }

    public function test_customer_edit_form_offers_admin_role_only_to_superadmin(): void
    {
        $customer = $this->account('customer');
        $editUrl = '/users/'.$customer->id.'/edit';
        $adminOption = '//select[@name="role"]/option[@value="admin"]';

        $response = $this->actingAsWebUser($this->account('admin'))->get($editUrl)->assertOk();
        $xpath = $this->xpath($response->getContent());
        $this->assertSame(0, $xpath->query($adminOption)->length);
        $this->assertSame(1, $xpath->query('//select[@name="role"]/option[@value="customer"]')->length);
        $this->get($editUrl.'?role=admin')->assertForbidden();

        $response = $this->actingAsWebUser($this->account('superadmin'))->get($editUrl)->assertOk();
        $this->assertSame(1, $this->xpath($response->getContent())->query($adminOption)->length);
    }

    public function test_admin_cannot_promote_a_customer_to_assign_internal_credentials(): void
    {
        $customer = $this->account('customer');
        $original = $customer->fresh()->getAttributes();

        $this->actingAsWebUser($this->account('admin'))->put('/users/'.$customer->id, array_merge($this->profile($customer), [
            'role' => 'admin',
            'password' => 'replacement-password',
            'password_confirmation' => 'replacement-password',
        ]))->assertForbidden();

        $this->assertSame($original, $customer->fresh()->getAttributes());
    }

    public function test_superadmin_can_promote_a_customer_with_new_credentials(): void
    {
        $customer = $this->account('customer');
        $oldRememberToken = $customer->remember_token;
        $customer->createToken('legacy-token');

        $this->actingAsWebUser($this->account('superadmin'))->put('/users/'.$customer->id, $this->profile($customer) + [
            'role' => 'admin',
            'password' => 'replacement-password',
            'password_confirmation' => 'replacement-password',
        ])->assertSessionHasNoErrors()->assertRedirect('/users/'.$customer->id);

        $customer->refresh();
        $this->assertSame('Edited', $customer->name);
        $this->assertSame('admin', $customer->role);
        $this->assertTrue(Hash::check('replacement-password', $customer->password));
        $this->assertNotSame($oldRememberToken, $customer->remember_token);
        $this->assertSame(60, strlen($customer->remember_token));
        $this->assertSame(0, $customer->tokens()->count());
    }

    public function test_failed_token_revocation_rolls_back_customer_promotion(): void
    {
        $customer = $this->account('customer');
        $customer->createToken('legacy-token');

        $original = $customer->fresh()->getAttributes();
        $originalTokens = $customer->tokens()->orderBy('id')->get()->map->getAttributes()->all();
        $actor = $this->account('superadmin');
        $connection = $customer->getConnection();
        $failure = new RuntimeException('Injected failure after token deletion.');
        $userWrites = 0;

        $connection->listen(function (QueryExecuted $query) use ($connection, $failure, &$userWrites): void {
            if ($query->connection !== $connection) {
                return;
            }

            if (str_starts_with($query->sql, 'update "users" ')) {
                $userWrites++;
            }

            throw_if(str_starts_with($query->sql, 'delete from "personal_access_tokens" '), $failure);
        });

        $this->withoutExceptionHandling();

        try {
            $this->actingAsWebUser($actor)->put('/users/'.$customer->id, $this->profile($customer) + [
                'role' => 'admin',
                'password' => 'replacement-password',
                'password_confirmation' => 'replacement-password',
                'data' => ['source' => 'promotion'],
            ]);
            $this->fail('Expected the token deletion listener to interrupt the promotion.');
        } catch (RuntimeException $runtimeException) {
            $this->assertSame($failure, $runtimeException);
        }

        $this->assertSame($original, $customer->fresh()->getAttributes());
        $this->assertSame($originalTokens, $customer->tokens()->orderBy('id')->get()->map->getAttributes()->all());
        $this->assertSame(1, $userWrites);
    }

    public function test_superadmin_can_create_internal_credentials(): void
    {
        $data = $this->newAccount('admin');
        $this->actingAsWebUser($this->account('superadmin'))->post('/users', $data)
            ->assertSessionHasNoErrors()->assertRedirect();

        $target = User::query()->where('email', $data['email'])->firstOrFail();
        $this->assertSame('admin', $target->role);
        $this->assertTrue(Hash::check($data['password'], $target->password));
    }

    #[DataProvider('webRoles')]
    public function test_internal_accounts_change_their_own_password_with_current_password(string $role): void
    {
        $user = $this->account($role);
        $other = $this->account('admin');
        $otherHash = $other->password;
        $oldRememberToken = $user->remember_token;
        $user->createToken('old-token');

        $this->actingAsWebUser($user)->get('/account/password')->assertOk();
        $sessionId = session()->getId();
        $this->from('/account/password')->put('/account/password', [
            'current_password' => 'password',
            'password' => 'replacement-password',
            'password_confirmation' => 'replacement-password',
            'user_id' => $other->id,
            'role' => 'superadmin',
        ])->assertSessionHasNoErrors()->assertRedirect('/login');
        $this->assertGuest();

        $user->refresh();
        $this->assertTrue(Hash::check('replacement-password', $user->password));
        $this->assertSame($role, $user->role);
        $this->assertSame($otherHash, $other->fresh()->password);
        $this->assertNotSame($oldRememberToken, $user->remember_token);
        $this->assertSame(0, $user->tokens()->count());
        $this->assertNotSame($sessionId, session()->getId());
    }

    public function test_current_password_and_confirmation_are_required_for_own_password_changes(): void
    {
        $user = $this->account('admin');
        $originalHash = $user->password;
        $this->actingAsWebUser($user);

        $this->put('/account/password', [
            'current_password' => 'incorrect',
            'password' => 'replacement-password',
            'password_confirmation' => 'replacement-password',
        ])->assertSessionHasErrors('current_password')->assertSessionMissing('_old_input.current_password');
        $this->put('/account/password', [
            'current_password' => 'password',
            'password' => 'replacement-password',
            'password_confirmation' => 'different-password',
        ])->assertSessionHasErrors('password');

        $this->assertSame($originalHash, $user->fresh()->password);
    }

    public function test_current_password_preserves_significant_whitespace(): void
    {
        $user = $this->account('admin');
        $user->update(['password' => Hash::make(' password ')]);

        $this->actingAsWebUser($user->refresh())->put('/account/password', [
            'current_password' => ' password ',
            'password' => 'replacement-password',
            'password_confirmation' => 'replacement-password',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertTrue(Hash::check('replacement-password', $user->fresh()->password));
    }

    #[DataProvider('administrativeRoles')]
    public function test_administrative_form_cannot_bypass_current_password_for_self(string $role): void
    {
        $user = $this->account($role);
        $originalHash = $user->password;

        $this->actingAsWebUser($user)->put('/users/'.$user->id, array_merge($this->profile($user), [
            'password' => 'replacement-password',
            'password_confirmation' => 'replacement-password',
        ]))->assertForbidden();

        $this->assertSame($originalHash, $user->fresh()->password);
    }

    public function test_guest_cannot_change_passwords(): void
    {
        $user = $this->account('admin');
        $originalHash = $user->password;

        $this->get('/account/password')->assertRedirect('/login');
        $this->put('/account/password', [])->assertRedirect('/login');
        $this->put('/users/'.$user->id, $this->profile($user))->assertRedirect('/login');

        $this->assertSame($originalHash, $user->fresh()->password);
    }

    public function test_customer_cannot_trigger_an_administrative_side_effect(): void
    {
        $called = false;
        $this->actingAs($this->account('customer'));

        $response = (new Admin)->handle(Request::create('/users'), function () use (&$called): Response {
            $called = true;

            return new Response('mutated');
        });

        $this->assertFalse($called);
        $this->assertTrue($response->isRedirect(route('login')));
    }

    public static function internalRoles(): array
    {
        return [['admin'], ['superadmin'], ['financial'], ['staff']];
    }

    #[DataProvider('nonSuperadminWebRoles')]
    public function test_only_superadmin_can_manage_staff(string $role): void
    {
        $staff = $this->account('staff');
        $original = $staff->fresh()->getAttributes();
        $token = $staff->createToken('existing');
        $this->actingAsWebUser($this->account($role));

        $this->get('/users/'.$staff->id)->assertForbidden();
        $this->get('/users/'.$staff->id.'/edit')->assertForbidden();
        $this->put('/users/'.$staff->id, $this->profile($staff))->assertForbidden();
        $this->delete('/users/'.$staff->id)->assertForbidden();
        $this->post('/users/canapero/'.$staff->id)->assertForbidden();
        $this->post('/tokens/'.$staff->id, ['name' => 'injected'])->assertForbidden();
        $this->delete('/tokens/'.$staff->id.'/'.$token->accessToken->id)->assertForbidden();

        $this->assertSame($original, $staff->fresh()->getAttributes());
        $this->assertSame(1, $staff->tokens()->count());
    }

    public function test_superadmin_can_manage_staff_data_and_tokens(): void
    {
        $staff = $this->account('staff');
        $token = $staff->createToken('existing');
        $this->actingAsWebUser($this->account('superadmin'));

        $this->get('/users/'.$staff->id)->assertOk();
        $this->get('/users/'.$staff->id.'/edit')->assertOk();
        $this->put('/users/'.$staff->id, $this->profile($staff))->assertSessionHasNoErrors()->assertRedirect();
        $this->post('/tokens/'.$staff->id, ['name' => 'managed'])->assertRedirect();
        $this->delete('/tokens/'.$staff->id.'/'.$token->accessToken->id)->assertRedirect();

        $this->assertSame('Edited', $staff->fresh()->name);
        $this->assertSame('staff', $staff->fresh()->role);
        $this->assertSame(1, $staff->tokens()->count());
    }

    public static function webRoles(): array
    {
        return [['admin'], ['superadmin'], ['financial']];
    }

    public static function nonSuperadminWebRoles(): array
    {
        return [['admin'], ['financial']];
    }

    public static function administrativeRoles(): array
    {
        return [['admin'], ['superadmin']];
    }

    private function account(string $role): User
    {
        return User::factory()->create(['role' => $role, 'last_name' => 'Security']);
    }

    private function profile(User $user): array
    {
        return ['name' => 'Edited', 'last_name' => 'Security', 'email' => $user->email];
    }

    private function newAccount(string $role): array
    {
        return [
            'name' => 'New',
            'last_name' => 'Internal',
            'email' => 'new-internal@example.test',
            'role' => $role,
            'password' => 'new-account-password',
            'password_confirmation' => 'new-account-password',
        ];
    }

    private function assertNoPasswordInputs(string $html): void
    {
        $xpath = $this->xpath($html);

        $this->assertSame(0, $xpath->query('//input[@type="password" or @name="password" or @name="password_confirmation" or @name="current_password"]')->length);
    }

    private function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);

        return new DOMXPath($document);
    }
}
