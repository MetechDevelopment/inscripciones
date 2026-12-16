<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(User::class, 'user');
    }

    public function index(Request $request): Factory|View
    {
        $role = $request->user()->role === 'financial' ? 'customer' : $request->input('role', 'customer');
        validator(['role' => $role], ['role' => ['required', 'in:customer,admin']])->validate();

        return view('users.index', [
            'role' => $role,
        ]);
    }

    public function create(Request $request): Factory|View
    {
        $role = $request->input('role', 'customer');
        validator(['role' => $role], ['role' => ['required', 'in:customer,admin']])->validate();
        abort_if($role !== 'customer' && $request->user()->role !== 'superadmin', 403);

        return view('users.create', ['role' => $role]);
    }

    public function store(Request $request): RedirectResponse
    {
        $role = $request->input('role');
        abort_if($role !== 'customer' && $request->user()->role !== 'superadmin', 403);

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'role' => ['required', 'in:admin,customer'],
            'password' => [
                Rule::excludeIf($role === 'customer'),
                'required', 'string', 'min:8', 'max:255', 'confirmed',
            ],
            'tax_id' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'company' => ['nullable', 'string', 'max:255'],
            'position' => ['nullable', 'string', 'max:255'],
            'data' => ['nullable', 'array'],
        ]);

        $user = User::query()->create([
            'name' => $request->name,
            'last_name' => $request->last_name,
            'email' => $request->email,
            'password' => $role === 'customer' ? null : bcrypt($request->password),
            'tax_id' => $request->tax_id,
            'phone' => $request->phone,
            'company' => $request->company,
            'position' => $request->position,
            'role' => $role,
            'data' => $request->data,
        ]);

        return to_route('users.show', ['user' => $user]);
    }

    public function show(User $user): Factory|View
    {
        $user->load('registrations');

        return view('users.show', [
            'user' => $user,
        ]);
    }

    public function edit(Request $request, User $user): Factory|View
    {
        $actor = $request->user();
        $role = $actor->role === 'financial' ? $user->role : $request->input('role', $user->role);
        validator(['role' => $role], ['role' => ['required', Rule::in(array_unique([$user->role, 'admin', 'customer']))]])->validate();
        abort_if($user->role === 'customer' && $role !== 'customer' && $actor->role !== 'superadmin', 403);

        return view('users.edit', [
            'user' => $user,
            'role' => $role,
            'canSetPassword' => $actor->role === 'superadmin' && ! $actor->is($user) && $role !== 'customer',
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();
        $isFinancial = $actor->role === 'financial';
        $role = $isFinancial ? $user->role : $request->input('role', $user->role);
        $promotingCustomer = $user->role === 'customer' && $role !== 'customer';

        if ($promotingCustomer) {
            abort_unless($actor->role === 'superadmin', 403);
        }

        if ($user->role !== 'customer' && $request->filled('password')) {
            $this->authorize('updatePassword', $user);
        }

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users')->ignore($user->id),
            ],
            'role' => $isFinancial ? ['exclude'] : ['sometimes', Rule::in(array_unique([$user->role, 'admin', 'customer']))],
            'tax_id' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'password' => [
                Rule::excludeIf($role === 'customer' || $isFinancial),
                Rule::requiredIf($promotingCustomer),
                'nullable', 'string', 'min:8', 'max:255', 'confirmed',
            ],
            'company' => ['nullable', 'string', 'max:255'],
            'position' => ['nullable', 'string', 'max:255'],
            'data' => ['nullable', 'array'],
        ]);

        $attributes = [
            'name' => $request->name,
            'last_name' => $request->last_name,
            'email' => $request->email,
            'tax_id' => $request->tax_id,
            'phone' => $request->phone,
            'company' => $request->company,
            'position' => $request->position,
            'role' => $role,
        ];

        if ($request->data !== null && $request->data !== []) {
            $currentData = is_array($user->data) ? $user->data : [];
            $attributes['data'] = array_unique(array_merge($currentData, $request->data), SORT_REGULAR);

            if (array_is_list($currentData) && array_is_list($request->data)) {
                $attributes['data'] = array_values($attributes['data']);
            }
        }

        $changingPassword = $role !== 'customer' && ! $isFinancial && $request->filled('password');

        if ($changingPassword) {
            $attributes['password'] = bcrypt($request->password);
            $attributes['remember_token'] = Str::random(60);
        }

        $user->getConnection()->transaction(function () use ($user, $attributes, $changingPassword): void {
            $saved = $user->forceFill($attributes)->save();

            if ($saved && $changingPassword) {
                $user->tokens()->delete();
            }
        });

        return to_route('users.show', ['user' => $user, 'role' => $request->query('list_role')] + $request->only('search', 'page'));
    }

    public function destroy(User $user): RedirectResponse
    {
        $user->delete();

        return to_route('users.index');
    }
}
