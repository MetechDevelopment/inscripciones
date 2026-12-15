@extends('layouts.public')

@section('content')
    <x-auth-shell :step="1" heading="Bienvenido de nuevo"
        description="Introduce tus credenciales. Después te enviaremos un código por email para verificar tu acceso." icon="key">
        <form method="POST" action="{{ route('login') }}" class="space-y-5">
            @csrf

            <flux:field>
                <flux:label for="email">{{ __('E-Mail Address') }}</flux:label>
                <flux:input id="email" type="email" name="email" icon="envelope" value="{{ old('email') }}" placeholder="nombre@empresa.com"
                    required autocomplete="email" autofocus />
                <flux:error name="email" />
            </flux:field>

            <flux:field>
                <flux:label for="password">{{ __('Password') }}</flux:label>
                <flux:input id="password" type="password" name="password" icon="lock-closed" placeholder="Tu contraseña" required
                    autocomplete="current-password" viewable />
                <flux:error name="password" />
            </flux:field>

            <flux:button type="submit" variant="primary" icon:trailing="arrow-right" class="w-full">Continuar</flux:button>
        </form>

        <flux:separator class="my-6" />

        <div class="flex items-start gap-3">
            <flux:icon.envelope class="mt-0.5 size-4 shrink-0 text-zinc-400" />
            <flux:text size="sm">Ten a mano tu correo: lo necesitarás en el siguiente paso.</flux:text>
        </div>
    </x-auth-shell>
@endsection
