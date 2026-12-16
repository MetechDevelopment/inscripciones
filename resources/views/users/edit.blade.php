@extends('layouts.app')

@section('content')
    <section class="space-y-6">
        <flux:link :href="route('users.index', request()->only('search', 'page') + ['role' => request('list_role', 'customer')])">Volver a usuarios</flux:link>
        <div class="space-y-2">
            <flux:badge color="blue">Usuarios</flux:badge>
            <flux:heading size="xl" level="1">Editar Usuario</flux:heading>
            <flux:text>Actualiza los datos del usuario.</flux:text>
        </div>

        <flux:card>
            <form action="{{ route('users.update', ['user' => $user] + request()->only('list_role', 'search', 'page')) }}" method="POST" class="space-y-8">
                @method('PUT')
                @csrf

                <x-public-identifiers :identifiers="['Usuario' => $user->public_id]" />

                <div class="grid gap-4 2xl:grid-cols-12">
                    <flux:field class="2xl:col-span-5">
                        <flux:label for="name">Nombre</flux:label>
                        <flux:input id="name" name="name" value="{{ old('name', $user->name) }}" required autofocus />
                        <flux:error name="name" />
                    </flux:field>

                    <flux:field class="2xl:col-span-5">
                        <flux:label for="last_name">Apellidos</flux:label>
                        <flux:input id="last_name" name="last_name" value="{{ old('last_name', $user->last_name) }}" required />
                        <flux:error name="last_name" />
                    </flux:field>

                    <flux:field class="2xl:col-span-2">
                        <flux:label for="tax_id">DNI</flux:label>
                        <flux:input id="tax_id" name="tax_id" value="{{ old('tax_id', $user->tax_id) }}" />
                        <flux:error name="tax_id" />
                    </flux:field>
                </div>

                <div class="grid gap-4 2xl:grid-cols-10">
                    <flux:field class="2xl:col-span-5">
                        <flux:label for="email">Email</flux:label>
                        <flux:input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" required />
                        <flux:error name="email" />
                    </flux:field>

                    <flux:field class="2xl:col-span-5">
                        <flux:label for="phone">Teléfono</flux:label>
                        <flux:input id="phone" name="phone" value="{{ old('phone', $user->phone) }}" />
                        <flux:error name="phone" />
                    </flux:field>
                </div>

                @if ($canSetPassword)
                    <details @if ($user->role === 'customer' || $errors->has('password')) open @endif>
                        <summary class="mb-3 cursor-pointer">{{ $user->role === 'customer' ? 'Contraseña para la nueva cuenta de administración' : 'Cambiar contraseña' }}</summary>
                    <div class="grid gap-4 xl:grid-cols-2">
                        <flux:field>
                            <flux:label for="password">{{ $user->role === 'customer' ? 'Contraseña' : 'Contraseña (opcional)' }}</flux:label>
                            <flux:input id="password" name="password" type="password" :required="$user->role === 'customer'" autocomplete="new-password" minlength="8"
                                maxlength="255" />
                            <flux:error name="password" />
                        </flux:field>

                        <flux:field>
                            <flux:label for="password_confirmation">Confirmar contraseña</flux:label>
                            <flux:input id="password_confirmation" name="password_confirmation" type="password" :required="$user->role === 'customer'"
                                autocomplete="new-password" minlength="8" maxlength="255" />
                            <flux:error name="password_confirmation" />
                        </flux:field>
                    </div>
                    </details>
                @endif

                <div class="grid gap-4 2xl:grid-cols-12">
                    <flux:field class="2xl:col-span-5">
                        <flux:label for="company">Empresa</flux:label>
                        <flux:input id="company" name="company" value="{{ old('company', $user->company) }}" />
                        <flux:error name="company" />
                    </flux:field>

                    <flux:field class="2xl:col-span-5">
                        <flux:label for="position">Cargo</flux:label>
                        <flux:input id="position" name="position" value="{{ old('position', $user->position) }}" />
                        <flux:error name="position" />
                    </flux:field>

                    @if (Auth::user()->role !== 'financial')
                        <flux:field class="2xl:col-span-2">
                            <flux:label for="role">Rol</flux:label>
                            <flux:select id="role" name="role" required
                                onchange="const url = new URL(window.location.href); url.searchParams.set('role', this.value); window.location.assign(url)">
                                @foreach (array_unique(['customer', $user->role, 'admin']) as $option)
                                    @continue($option === 'admin' && $user->role === 'customer' && Auth::user()->role !== 'superadmin')
                                    <flux:select.option :value="$option" :selected="$role === $option">
                                        {{ $option === 'customer' ? 'Asistente' : ($option === 'financial' ? 'Financiero' : ucfirst($option)) }}
                                    </flux:select.option>
                                @endforeach
                            </flux:select>
                            @if ($user->role !== 'customer' || Auth::user()->role === 'superadmin')
                                <flux:description>Cambiar el rol recarga el formulario.</flux:description>
                            @endif
                            <flux:error name="role" />
                        </flux:field>
                    @endif
                </div>

                <div class="flex items-center justify-end gap-3">
                    @if (Auth::user()->can('delete', $user) && !$user->registrations->count())
                        <flux:modal.trigger name="delete-user">
                            <flux:button type="button" variant="danger">Eliminar</flux:button>
                        </flux:modal.trigger>
                    @endif

                    <flux:button type="submit" variant="primary">Guardar</flux:button>
                </div>
            </form>
        </flux:card>
    </section>

    @if (Auth::user()->can('delete', $user) && !$user->registrations->count())
        <flux:modal name="delete-user">
            <div class="space-y-4">
                <flux:heading size="lg">Eliminar usuario</flux:heading>
                <flux:text>¿Seguro que quieres eliminar el usuario "{{ $user->full_name }}"?</flux:text>

                <form action="{{ route('users.destroy', ['user' => $user]) }}" method="POST" class="flex justify-end">
                    @csrf
                    @method('delete')
                    <flux:button type="submit" variant="danger">Eliminar</flux:button>
                </form>
            </div>
        </flux:modal>
    @endif
@endsection
