@extends('layouts.app')

@section('content')
    <section class="space-y-6">
        <div class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
            <div class="space-y-2">
                <flux:badge color="blue">Inscripción</flux:badge>
                <flux:heading size="xl" level="1">{{ $registration->product->name }}</flux:heading>
            </div>

            <flux:button variant="primary" href="{{ route('registrations.edit', ['registration' => $registration]) }}" icon="pencil-square">
                Editar
            </flux:button>
        </div>

        <flux:card>
            <div class="grid gap-4 xl:grid-cols-2">
                <div class="rounded-2xl bg-zinc-50 p-4 dark:bg-zinc-800/70">
                    <flux:text size="sm">Asistente</flux:text>
                    <flux:heading size="base">
                        {{ $registration->user->full_name }} {{ '<' . $registration->user->email . '>' }}
                    </flux:heading>
                </div>

                <div class="rounded-2xl bg-zinc-50 p-4 dark:bg-zinc-800/70">
                    <flux:text size="sm">Fecha de inscripción</flux:text>
                    <flux:heading size="base">{{ $registration->created_at->format('d-m-Y / H:i') }}</flux:heading>
                </div>

                <div class="rounded-2xl bg-zinc-50 p-4 dark:bg-zinc-800/70">
                    <flux:text size="sm">Tipo</flux:text>
                    <flux:heading size="base">{{ $registration->type }}</flux:heading>
                </div>

                <div class="rounded-2xl bg-zinc-50 p-4 dark:bg-zinc-800/70">
                    <flux:text size="sm">Estado</flux:text>
                    <flux:heading size="base">{{ __('registration.'.$registration->status) }}</flux:heading>
                </div>
            </div>
        </flux:card>

        <x-public-identifiers :identifiers="['Inscripción' => $registration->public_id, 'Compra' => $registration->checkout->public_id, 'Usuario' => $registration->user->public_id]" />
    </section>
@endsection
