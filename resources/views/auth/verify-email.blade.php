@extends('layouts.public')

@section('content')
    <section class="mx-auto w-full max-w-2xl px-4 py-10">
        <flux:card class="space-y-6">
            <div class="space-y-2">
                <flux:badge color="blue">Verificación</flux:badge>
                <flux:heading size="xl" level="1">{{ __('Verify Your Email Address') }}</flux:heading>
            </div>

            @if (session('status') === 'verification-link-sent')
                <flux:callout color="green" icon="check-circle">
                    {{ __('A new verification link has been sent to your email address.') }}
                </flux:callout>
            @endif

            <flux:text>{{ __('Before proceeding, please check your email for a verification link.') }}</flux:text>
            <flux:text>{{ __('If you did not receive the email') }},</flux:text>

            <form method="POST" action="{{ route('verification.send') }}">
                @csrf
                <flux:button type="submit" variant="subtle">{{ __('click here to request another') }}</flux:button>
            </form>
        </flux:card>
    </section>
@endsection
