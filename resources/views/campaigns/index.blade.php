@extends('layouts.app')

@section('content')
    <section class="space-y-6">
        <div class="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
            <div class="space-y-2">
                <flux:heading size="xl" level="1">Campañas</flux:heading>
                <flux:text>Gestiona tus campañas y utiliza una existente como punto de partida.</flux:text>
            </div>

            @if (Auth::user()->role === 'superadmin')
                <flux:button variant="primary" href="{{ route('campaigns.create') }}" icon="plus">Crear campaña</flux:button>
            @endif
        </div>

        <flux:card class="min-w-0">
            <livewire:campaigns.table />
        </flux:card>
    </section>
@endsection
