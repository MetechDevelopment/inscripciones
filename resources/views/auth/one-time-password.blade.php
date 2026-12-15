@extends('layouts.public')

@section('content')
    <x-auth-shell :step="2" heading="Revisa tu correo"
        description="Te hemos enviado un código de acceso. Introdúcelo aquí para completar el inicio de sesión." icon="envelope-open">
        @if (session('status'))
            <flux:callout variant="success" icon="check-circle" class="mb-6" role="status">
                <flux:callout.text>{{ session('status') }}</flux:callout.text>
            </flux:callout>
        @endif

        <form method="POST" action="{{ route('login.code.verify') }}" class="space-y-5">
            @csrf

            <flux:field>
                <flux:label for="code">Código de acceso</flux:label>
                <flux:input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}"
                    minlength="6" maxlength="6" placeholder="000000" aria-describedby="code-hint"
                    input:class="h-14! text-center font-mono text-2xl! tracking-[0.35em] sm:text-3xl!" required autofocus />
                <flux:description id="code-hint">6 dígitos · Caduca en 2 minutos · Un solo uso</flux:description>
                <flux:error name="code" />
            </flux:field>

            <flux:button type="submit" variant="primary" icon:trailing="arrow-right" class="w-full">Verificar y entrar</flux:button>
        </form>

        <flux:separator class="my-6" />

        <div class="space-y-4 text-center">
            <div class="space-y-1">
                <flux:heading size="sm">¿No has recibido el código?</flux:heading>
                <flux:text size="sm">Revisa la carpeta de spam o solicita uno nuevo.</flux:text>
            </div>

            <form method="POST" action="{{ route('login.code.resend') }}">
                @csrf
                <flux:button type="submit" variant="filled" icon="envelope" class="w-full">Reenviar código</flux:button>
            </form>

            <flux:text size="sm">Puedes solicitar un nuevo código pasados 60 segundos.</flux:text>
            <flux:link href="{{ route('login') }}" class="inline-flex items-center gap-2 text-sm">
                <flux:icon.arrow-left class="size-4" />
                Volver al inicio de sesión
            </flux:link>
        </div>
    </x-auth-shell>
@endsection
