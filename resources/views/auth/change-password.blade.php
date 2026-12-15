@extends('layouts.app')

@section('content')
    <section class="mx-auto w-full max-w-2xl space-y-6">
        <div class="space-y-2">
            <flux:badge color="blue">Seguridad</flux:badge>
            <flux:heading size="xl" level="1">Cambiar contraseña</flux:heading>
        </div>

        <flux:card class="space-y-6">
            @if (session('status'))
                <flux:callout color="green" icon="check-circle" role="status">{{ session('status') }}</flux:callout>
            @endif

            <form method="POST" action="{{ route('account.password.update') }}" class="space-y-5">
                @csrf
                @method('PUT')

                <flux:field>
                    <flux:label for="current_password">Contraseña actual</flux:label>
                    <flux:input id="current_password" name="current_password" type="password" required autocomplete="current-password" autofocus />
                    <flux:error name="current_password" />
                </flux:field>

                <flux:field>
                    <flux:label for="password">Nueva contraseña</flux:label>
                    <flux:input id="password" name="password" type="password" required minlength="8" maxlength="255" autocomplete="new-password" />
                    <flux:error name="password" />
                </flux:field>

                <flux:field>
                    <flux:label for="password_confirmation">Confirmar nueva contraseña</flux:label>
                    <flux:input id="password_confirmation" name="password_confirmation" type="password" required minlength="8" maxlength="255"
                        autocomplete="new-password" />
                    <flux:error name="password_confirmation" />
                </flux:field>

                <flux:button type="submit" variant="primary">Guardar contraseña</flux:button>
            </form>
        </flux:card>
    </section>
@endsection
