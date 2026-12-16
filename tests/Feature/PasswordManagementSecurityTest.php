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
use PHPUnit\Framework\Assert;
use RuntimeException;
use Tests\TestCase;

abstract class PasswordManagementSecurityTest extends TestCase
{
    use DatabaseTransactions;

    protected function account(string $role): User
    {
        return User::factory()->create(['role' => $role, 'last_name' => 'Security']);
    }

    /** @return array{name: string, last_name: string, email: string} */
    protected function profile(User $user): array
    {
        return ['name' => 'Edited', 'last_name' => 'Security', 'email' => $user->email];
    }

    /** @return array{name: string, last_name: string, email: string, role: string, password: string, password_confirmation: string} */
    protected function newAccount(string $role): array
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

    protected function assertNoPasswordInputs(string $html): void
    {
        $xpath = $this->xpath($html);

        expect($xpath->evaluate('count(//input[@type="password" or @name="password" or @name="password_confirmation" or @name="current_password"])'))->toBe(0.0);
    }

    protected function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="UTF-8">'.$html);

        return new DOMXPath($document);
    }
}

pest()->extend(PasswordManagementSecurityTest::class);

test('financial can list view and edit only customers without password fields', function (): void {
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
    $html = $response->getContent();
    Assert::assertIsString($html);
    $this->assertNoPasswordInputs($html);
    expect($response->getContent())->not->toContain('name="role"')
        ->and($response->getContent())->not->toContain('deleteModal');

    $this->put('/users/'.$customer->id, $this->profile($customer))
        ->assertSessionHasNoErrors()->assertRedirect('/users/'.$customer->id);

    $customer->refresh();
    expect($customer->name)->toBe('Edited')
        ->and($customer->role)->toBe('customer')
        ->and($customer->password)->toBe($originalHash);
});

test('financial customer edit persists profile and merges metadata', function (?array $stored, array $expected): void {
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
    expect($customer->only(array_keys($profile)))->toBe($profile)
        ->and($customer->data)->toBe($expected);
})->with('customerMetadata');

dataset('customerMetadata', function (): array {
    return [
        'null metadata' => [null, ['tier' => 'new', ['event' => 'repeat'], ['event' => 'added']]],
        'populated metadata' => [
            ['source' => 'existing', 'tier' => 'old', ['event' => 'repeat']],
            ['source' => 'existing', 'tier' => 'new', ['event' => 'repeat'], 2 => ['event' => 'added']],
        ],
    ];
});

test('financial cannot inject role or password when editing a customer', function (): void {
    $customer = $this->account('customer');
    $originalHash = $customer->password;

    $this->actingAsWebUser($this->account('financial'))->put('/users/'.$customer->id, array_merge($this->profile($customer), [
        'role' => 'superadmin',
        'password' => 'replacement-password',
        'password_confirmation' => 'replacement-password',
    ]))->assertSessionHasNoErrors()->assertRedirect();

    $customer->refresh();
    expect($customer->name)->toBe('Edited')
        ->and($customer->role)->toBe('customer')
        ->and($customer->password)->toBe($originalHash);
});

test('financial cannot read or modify internal accounts', function (string $role): void {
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

    expect($target->fresh()->getAttributes())->toBe($original)
        ->and($target->tokens()->count())->toBe(1);
})->with('internalRoles');

test('financial cannot create or delete users', function (): void {
    $customer = $this->account('customer');

    $this->actingAsWebUser($this->account('financial'))->get('/users/create')->assertForbidden();
    $this->post('/users', $this->newAccount('customer'))->assertForbidden();
    $this->delete('/users/'.$customer->id)->assertForbidden();

    expect($customer->fresh())->not->toBeNull()
        ->and(User::query()->where('email', 'new-internal@example.test')->exists())->toBeFalse();
});

test('superadmin customer forms do not contain password inputs', function (): void {
    $customer = $this->account('customer');
    $originalHash = $customer->password;
    $this->actingAsWebUser($this->account('superadmin'));

    foreach (['/users/create', '/users/'.$customer->id.'/edit'] as $url) {
        $html = $this->get($url)->assertOk()->getContent();
        Assert::assertIsString($html);
        $this->assertNoPasswordInputs($html);
    }
    $this->put('/users/'.$customer->id, array_merge($this->profile($customer), [
        'password' => 'ignored-password',
    ]))->assertSessionHasNoErrors()->assertRedirect();

    expect($customer->fresh()->password)->toBe($originalHash);
    $data = $this->newAccount('customer');
    $data['password'] = 'ignored-password';
    $this->post('/users', $data)->assertSessionHasNoErrors()->assertRedirect();
    expect(User::query()->where('email', $data['email'])->firstOrFail()->password)->toBeNull();
});

test('only superadmin can change another internal accounts password', function (string $role): void {
    $target = $this->account($role);
    $oldRememberToken = $target->remember_token;
    $target->createToken('old-token');

    $this->actingAsWebUser($this->account('superadmin'))->put('/users/'.$target->id, array_merge($this->profile($target), [
        'password' => 'replacement-password',
        'password_confirmation' => 'replacement-password',
    ]))->assertSessionHasNoErrors()->assertRedirect('/users/'.$target->id);

    $target->refresh();
    expect(Hash::check('replacement-password', $target->password))->toBeTrue()
        ->and($target->role)->toBe($role)
        ->and($target->remember_token)->not->toBe($oldRememberToken)
        ->and($target->tokens()->count())->toBe(0);
})->with('internalRoles');

test('admin cannot change another password or create internal credentials', function (): void {
    $target = $this->account('admin');
    $original = $target->fresh()->getAttributes();
    $this->actingAsWebUser($this->account('admin'));

    $response = $this->get('/users/'.$target->id.'/edit')->assertOk();
    $html = $response->getContent();
    Assert::assertIsString($html);
    $this->assertNoPasswordInputs($html);
    $this->put('/users/'.$target->id, array_merge($this->profile($target), [
        'password' => 'replacement-password',
        'password_confirmation' => 'replacement-password',
    ]))->assertForbidden();
    $this->post('/users', $this->newAccount('admin'))->assertForbidden();
    $this->post('/tokens/'.$target->id, ['name' => 'injected'])->assertForbidden();

    expect($target->fresh()->getAttributes())->toBe($original)
        ->and(User::query()->where('email', 'new-internal@example.test')->exists())->toBeFalse();
});

test('customer edit form offers admin role only to superadmin', function (): void {
    $customer = $this->account('customer');
    $editUrl = '/users/'.$customer->id.'/edit';
    $adminOption = '//select[@name="role"]/option[@value="admin"]';

    $response = $this->actingAsWebUser($this->account('admin'))->get($editUrl)->assertOk();
    $html = $response->getContent();
    Assert::assertIsString($html);
    $xpath = $this->xpath($html);
    expect($xpath->evaluate('count('.$adminOption.')'))->toBe(0.0)
        ->and($xpath->evaluate('count(//select[@name="role"]/option[@value="customer"])'))->toBe(1.0);
    $this->get($editUrl.'?role=admin')->assertForbidden();

    $response = $this->actingAsWebUser($this->account('superadmin'))->get($editUrl)->assertOk();
    $html = $response->getContent();
    Assert::assertIsString($html);
    expect($this->xpath($html)->evaluate('count('.$adminOption.')'))->toBe(1.0);
});

test('admin cannot promote a customer to assign internal credentials', function (): void {
    $customer = $this->account('customer');
    $original = $customer->fresh()->getAttributes();

    $this->actingAsWebUser($this->account('admin'))->put('/users/'.$customer->id, array_merge($this->profile($customer), [
        'role' => 'admin',
        'password' => 'replacement-password',
        'password_confirmation' => 'replacement-password',
    ]))->assertForbidden();

    expect($customer->fresh()->getAttributes())->toBe($original);
});

test('superadmin can promote a customer with new credentials', function (): void {
    $customer = $this->account('customer');
    $oldRememberToken = $customer->remember_token;
    $customer->createToken('legacy-token');

    $this->actingAsWebUser($this->account('superadmin'))->put('/users/'.$customer->id, $this->profile($customer) + [
        'role' => 'admin',
        'password' => 'replacement-password',
        'password_confirmation' => 'replacement-password',
    ])->assertSessionHasNoErrors()->assertRedirect('/users/'.$customer->id);

    $customer->refresh();
    expect($customer->name)->toBe('Edited')
        ->and($customer->role)->toBe('admin')
        ->and(Hash::check('replacement-password', $customer->password))->toBeTrue()
        ->and($customer->remember_token)->not->toBe($oldRememberToken)
        ->and(strlen($customer->remember_token))->toBe(60)
        ->and($customer->tokens()->count())->toBe(0);
});

test('failed token revocation rolls back customer promotion', function (): void {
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
        expect($runtimeException)->toBe($failure);
    }

    expect($customer->fresh()->getAttributes())->toBe($original)
        ->and($customer->tokens()->orderBy('id')->get()->map->getAttributes()->all())->toBe($originalTokens)
        ->and($userWrites)->toBe(1);
});

test('superadmin can create internal credentials', function (): void {
    $data = $this->newAccount('admin');
    $this->actingAsWebUser($this->account('superadmin'))->post('/users', $data)
        ->assertSessionHasNoErrors()->assertRedirect();

    $target = User::query()->where('email', $data['email'])->firstOrFail();
    expect($target->role)->toBe('admin')
        ->and(Hash::check($data['password'], $target->password))->toBeTrue();
});

test('internal accounts change their own password with current password', function (string $role): void {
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
    expect(Hash::check('replacement-password', $user->password))->toBeTrue()
        ->and($user->role)->toBe($role)
        ->and($other->fresh()->password)->toBe($otherHash)
        ->and($user->remember_token)->not->toBe($oldRememberToken)
        ->and($user->tokens()->count())->toBe(0)
        ->and(session()->getId())->not->toBe($sessionId);
})->with('webRoles');

test('current password and confirmation are required for own password changes', function (): void {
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

    expect($user->fresh()->password)->toBe($originalHash);
});

test('current password preserves significant whitespace', function (): void {
    $user = $this->account('admin');
    $user->update(['password' => Hash::make(' password ')]);

    $this->actingAsWebUser($user->refresh())->put('/account/password', [
        'current_password' => ' password ',
        'password' => 'replacement-password',
        'password_confirmation' => 'replacement-password',
    ])->assertSessionHasNoErrors()->assertRedirect();

    expect(Hash::check('replacement-password', $user->fresh()->password))->toBeTrue();
});

test('administrative form cannot bypass current password for self', function (string $role): void {
    $user = $this->account($role);
    $originalHash = $user->password;

    $this->actingAsWebUser($user)->put('/users/'.$user->id, array_merge($this->profile($user), [
        'password' => 'replacement-password',
        'password_confirmation' => 'replacement-password',
    ]))->assertForbidden();

    expect($user->fresh()->password)->toBe($originalHash);
})->with('administrativeRoles');

test('guest cannot change passwords', function (): void {
    $user = $this->account('admin');
    $originalHash = $user->password;

    $this->get('/account/password')->assertRedirect('/login');
    $this->put('/account/password', [])->assertRedirect('/login');
    $this->put('/users/'.$user->id, $this->profile($user))->assertRedirect('/login');

    expect($user->fresh()->password)->toBe($originalHash);
});

test('customer cannot trigger an administrative side effect', function (): void {
    $called = false;
    $this->actingAs($this->account('customer'));

    $response = (new Admin)->handle(Request::create('/users'), function () use (&$called): Response {
        $called = true;

        return new Response('mutated');
    });

    expect($called)->toBeFalse()
        ->and($response->isRedirect(route('login')))->toBeTrue();
});

dataset('internalRoles', function (): array {
    return [['admin'], ['superadmin'], ['financial'], ['staff']];
});

test('only superadmin can manage staff', function (string $role): void {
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

    expect($staff->fresh()->getAttributes())->toBe($original)
        ->and($staff->tokens()->count())->toBe(1);
})->with('nonSuperadminWebRoles');

test('superadmin can manage staff data and tokens', function (): void {
    $staff = $this->account('staff');
    $token = $staff->createToken('existing');
    $this->actingAsWebUser($this->account('superadmin'));

    $this->get('/users/'.$staff->id)->assertOk();
    $this->get('/users/'.$staff->id.'/edit')->assertOk();
    $this->put('/users/'.$staff->id, $this->profile($staff))->assertSessionHasNoErrors()->assertRedirect();
    $this->post('/tokens/'.$staff->id, ['name' => 'managed'])->assertRedirect();
    $this->delete('/tokens/'.$staff->id.'/'.$token->accessToken->id)->assertRedirect();

    expect($staff->fresh()->name)->toBe('Edited')
        ->and($staff->fresh()->role)->toBe('staff')
        ->and($staff->tokens()->count())->toBe(1);
});

dataset('webRoles', function (): array {
    return [['admin'], ['superadmin'], ['financial']];
});

dataset('nonSuperadminWebRoles', function (): array {
    return [['admin'], ['financial']];
});

dataset('administrativeRoles', function (): array {
    return [['admin'], ['superadmin']];
});
