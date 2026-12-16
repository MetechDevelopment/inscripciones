@extends('layouts.app')

@section('content')
    <section class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <flux:heading size="xl" level="1">Gestión de usuarios</flux:heading>
                @if (Auth::user()->role === 'financial')
                    <flux:text>Listado de asistentes.</flux:text>
                @endif
            </div>

            @if (Auth::user()->role !== 'financial')
                @can('create', \App\Models\User::class)
                    <flux:button variant="primary" href="{{ route('users.create') }}" icon="plus">Crear usuario</flux:button>
                @endcan
            @endif
        </div>

        @if (Auth::user()->role !== 'financial')
            <flux:navbar aria-label="Tipo de usuario">
                <flux:navbar.item :href="route('users.index', ['role' => 'customer'])" :current="$role === 'customer'" :aria-current="$role === 'customer' ? 'page' : null">Asistentes</flux:navbar.item>
                <flux:navbar.item :href="route('users.index', ['role' => 'admin'])" :current="$role === 'admin'" :aria-current="$role === 'admin' ? 'page' : null">Administradores</flux:navbar.item>
            </flux:navbar>
        @endif

        <flux:card>
            <livewire:users.table :role="$role" />
        </flux:card>
    </section>
@endsection
