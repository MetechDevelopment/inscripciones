@extends('layouts.public')

@section('content')
    <section class="mx-auto w-full max-w-3xl px-4 py-10">
        <flux:card class="space-y-6">
            <div class="space-y-2">
                <flux:badge color="red">Pago</flux:badge>
                <flux:heading size="xl" level="1">{{ $checkout->campaign->name }}</flux:heading>
            </div>

            <div class="grid gap-4 md:grid-cols-2">
                <div class="rounded-2xl bg-zinc-50 p-4 dark:bg-zinc-800/70">
                    <flux:text size="sm"><strong>Asistente</strong></flux:text>
                    <flux:heading size="base">{{ $checkout->user->full_name }}</flux:heading>
                </div>
                <div class="rounded-2xl bg-zinc-50 p-4 dark:bg-zinc-800/70">
                    <flux:text size="sm"><strong>Precio</strong></flux:text>
                    <flux:heading size="base">{{ number_format((float) $checkout->amount, 2, ',', '.') }} EUR</flux:heading>
                </div>
            </div>

            <flux:callout color="red" icon="x-circle">
                Error al procesar el pago
            </flux:callout>

            <div class="flex justify-center">
                <flux:button variant="primary" href="{{ route('checkouts', ['checkout' => $checkout, 't' => $checkout->token]) }}">
                    Reintentar
                </flux:button>
            </div>
        </flux:card>
    </section>
@endsection

@if (isset($checkout))
    @include('partials.' . $checkout->campaign->partner->client->slug . '.error')
@endif
