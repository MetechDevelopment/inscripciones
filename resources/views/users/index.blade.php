@extends('layouts.app')

@section('content')
    <section class="space-y-6">
        <div class="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
            <div class="space-y-2">

                <flux:heading size="xl" level="1">Gestión de usuarios</flux:heading>
                <flux:text>{{ Auth::user()->role === 'financial' ? 'Listado de asistentes.' : 'Listado de asistentes y administradores.' }}</flux:text>
            </div>

            @if (Auth::user()->role !== 'financial')
                <div class="flex flex-wrap gap-2">
                    @if ($role === 'admin')
                        <flux:button variant="subtle" href="{{ route('users.index', ['role' => 'customer']) }}">Asistentes</flux:button>
                    @else
                        <flux:button variant="subtle" href="{{ route('users.index', ['role' => 'admin']) }}">Administradores</flux:button>
                    @endif

                    @can('create', \App\Models\User::class)
                        <flux:button variant="primary" href="{{ route('users.create') }}" icon="plus">Crear usuario</flux:button>
                    @endcan
                </div>
            @endif
        </div>

        <flux:card>
            <livewire:users.table :role="$role" />
        </flux:card>
    </section>
@endsection
