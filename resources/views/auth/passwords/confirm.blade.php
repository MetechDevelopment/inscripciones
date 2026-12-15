@extends('layouts.public')

@section('content')
    <section class="mx-auto w-full max-w-2xl px-4 py-10">
        <flux:card class="space-y-6">
            <div class="space-y-2">
                <flux:badge color="blue">Seguridad</flux:badge>
                <flux:heading size="xl" level="1">{{ __('Confirm Password') }}</flux:heading>
            </div>

            <flux:text>{{ __('Please confirm your password before continuing.') }}</flux:text>

            <form method="POST" action="{{ route('password.confirm') }}" class="space-y-5">
                @csrf

                <flux:field>
                    <flux:label for="password">{{ __('Password') }}</flux:label>
                    <flux:input id="password" type="password" name="password" required autocomplete="current-password" />
                    <flux:error name="password" />
                </flux:field>

                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <flux:button type="submit" variant="primary">{{ __('Confirm Password') }}</flux:button>
                </div>
            </form>
        </flux:card>
    </section>
@endsection
