@extends('layouts.app')

@section('content')
    <section class="space-y-6">
        <div class="space-y-2">
            <flux:badge color="blue">Usuarios</flux:badge>
            <flux:heading size="xl" level="1">Nuevo Usuario</flux:heading>
            <flux:text>Alta manual de usuarios.</flux:text>
        </div>

        <flux:card>
            <form action="{{ route('users.store') }}" method="POST" class="space-y-8">
                @csrf

                <div class="grid gap-4 2xl:grid-cols-12">
                    <flux:field class="2xl:col-span-5">
                        <flux:label for="name">Nombre</flux:label>
                        <flux:input id="name" name="name" value="{{ old('name') }}" required autofocus />
                        <flux:error name="name" />
                    </flux:field>

                    <flux:field class="2xl:col-span-5">
                        <flux:label for="last_name">Apellidos</flux:label>
                        <flux:input id="last_name" name="last_name" value="{{ old('last_name') }}" required />
                        <flux:error name="last_name" />
                    </flux:field>

                    <flux:field class="2xl:col-span-2">
                        <flux:label for="tax_id">DNI</flux:label>
                        <flux:input id="tax_id" name="tax_id" value="{{ old('tax_id') }}" />
                        <flux:error name="tax_id" />
                    </flux:field>
                </div>

                <div class="grid gap-4 2xl:grid-cols-10">
                    <flux:field class="2xl:col-span-5">
                        <flux:label for="email">Email</flux:label>
                        <flux:input id="email" name="email" type="email" value="{{ old('email') }}" required />
                        <flux:error name="email" />
                    </flux:field>

                    <flux:field class="2xl:col-span-5">
                        <flux:label for="phone">Teléfono</flux:label>
                        <flux:input id="phone" name="phone" value="{{ old('phone') }}" />
                        <flux:error name="phone" />
                    </flux:field>
                </div>

                @if (Auth::user()->role === 'superadmin' && $role === 'admin')
                    <flux:separator />

                    <div class="grid gap-4 xl:grid-cols-2">
                        <flux:field>
                            <flux:label for="password">Contraseña</flux:label>
                            <flux:input id="password" name="password" type="password" required autocomplete="new-password" minlength="8"
                                maxlength="255" />
                            <flux:error name="password" />
                        </flux:field>

                        <flux:field>
                            <flux:label for="password_confirmation">Confirmar contraseña</flux:label>
                            <flux:input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password"
                                minlength="8" maxlength="255" />
                            <flux:error name="password_confirmation" />
                        </flux:field>
                    </div>

                    <flux:separator />
                @endif

                <div class="grid gap-4 2xl:grid-cols-12">
                    <flux:field class="2xl:col-span-5">
                        <flux:label for="company">Empresa</flux:label>
                        <flux:input id="company" name="company" value="{{ old('company') }}" />
                        <flux:error name="company" />
                    </flux:field>

                    <flux:field class="2xl:col-span-5">
                        <flux:label for="position">Cargo</flux:label>
                        <flux:input id="position" name="position" value="{{ old('position') }}" />
                        <flux:error name="position" />
                    </flux:field>

                    <flux:field class="2xl:col-span-2">
                        <flux:label for="role">Rol</flux:label>
                        <flux:select id="role" name="role" required
                            onchange="window.location.href = '{{ route('users.create') }}?role=' + encodeURIComponent(this.value)">
                            <flux:select.option value="customer" :selected="$role === 'customer'">Asistente</flux:select.option>
                            @if (Auth::user()->role === 'superadmin')
                                <flux:select.option value="admin" :selected="$role === 'admin'">Admin</flux:select.option>
                            @endif
                        </flux:select>
                        @if (Auth::user()->role === 'superadmin')
                            <flux:description>Elige el rol antes de completar los datos; cambiarlo recarga el formulario.</flux:description>
                        @endif
                        <flux:error name="role" />
                    </flux:field>
                </div>

                <div class="flex justify-end">
                    <flux:button type="submit" variant="primary">Guardar</flux:button>
                </div>
            </form>
        </flux:card>
    </section>
@endsection
