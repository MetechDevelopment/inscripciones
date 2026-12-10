<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(User::class, 'user');
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $role = $request->user()->role === 'financial' ? 'customer' : $request->input('role', 'customer');

        validator(['role' => $role], ['role' => 'required|in:customer,admin'])->validate();

        $users = User::where('role', $role)
            ->get();

        return view('users.index', [
            'users' => $users,
            'role' => $role,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create(Request $request)
    {
        $role = $request->input('role', 'customer');
        validator(['role' => $role], ['role' => 'required|in:customer,admin'])->validate();
        abort_if($role !== 'customer' && $request->user()->role !== 'superadmin', 403);

        return view('users.create', ['role' => $role]);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        abort_if($request->input('role') !== 'customer' && $request->user()->role !== 'superadmin', 403);

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'role' => ['required', 'in:admin,customer'],
            'password' => [
                Rule::excludeIf($request->role === 'customer'),
                'required', 'string', 'min:8', 'max:255', 'confirmed',
            ],
            'tax_id' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'company' => ['nullable', 'string', 'max:255'],
            'position' => ['nullable', 'string', 'max:255'],
            'data' => ['nullable', 'array'],
        ]);

        $user = User::create([
            'name' => $request->name,
            'last_name' => $request->last_name,
            'email' => $request->email,
            'password' => $request->role === 'customer' ? null : bcrypt($request->password),
            'tax_id' => $request->tax_id,
            'phone' => $request->phone,
            'company' => $request->company,
            'position' => $request->position,
            'role' => $request->role,
            'data' => $request->data,
        ]);

        return redirect()->route('users.show', ['user' => $user]);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show(User $user)
    {
        $user->load('registrations');

        return view('users.show', [
            'user' => $user,
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit(Request $request, User $user)
    {
        $role = $request->user()->role === 'financial' ? $user->role : $request->input('role', $user->role);
        validator(['role' => $role], ['role' => ['required', Rule::in(array_unique([$user->role, 'admin', 'customer']))]])->validate();
        abort_if($user->role === 'customer' && $role !== 'customer' && $request->user()->role !== 'superadmin', 403);

        return view('users.edit', [
            'user' => $user,
            'role' => $role,
            'canSetPassword' => $request->user()->role === 'superadmin' && ! $request->user()->is($user) && $role !== 'customer',
        ]);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, User $user)
    {
        $role = $request->user()->role === 'financial' ? $user->role : $request->input('role', $user->role);
        $promotingCustomer = $user->role === 'customer' && $role !== 'customer';

        if ($promotingCustomer) {
            abort_unless($request->user()->role === 'superadmin', 403);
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
            'role' => $request->user()->role === 'financial' ? ['exclude'] : ['sometimes', Rule::in(array_unique([$user->role, 'admin', 'customer']))],
            'tax_id' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'password' => [
                Rule::excludeIf($role === 'customer' || $request->user()->role === 'financial'),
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

        if ($request->data) {
            $attributes['data'] = array_unique(array_merge($user->data ?? [], $request->data), SORT_REGULAR);
        }

        $changingPassword = $role !== 'customer' && $request->user()->role !== 'financial' && $request->filled('password');

        if ($changingPassword) {
            $attributes['password'] = bcrypt($request->password);
            $attributes['remember_token'] = Str::random(60);
        }

        $user->getConnection()->transaction(function () use ($user, $attributes, $changingPassword) {
            $saved = $user->forceFill($attributes)->save();

            if ($saved && $changingPassword) {
                $user->tokens()->delete();
            }
        });

        return redirect()->route('users.show', ['user' => $user]);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy(User $user)
    {
        $user->delete();

        return redirect()->route('users.index');
    }
}
