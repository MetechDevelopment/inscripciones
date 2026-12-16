@extends('layouts.app')

@section('content')
    <section class="space-y-6">
        <div class="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
            <div class="space-y-2">
                <flux:badge color="blue">Inscripciones</flux:badge>
                <flux:heading size="xl" level="1">Inscripciones</flux:heading>
                <flux:text>Consulta y control de inscripciones del sistema.</flux:text>
            </div>

            <flux:button variant="primary" href="{{ route('registrations.create') }}" icon="plus">Crear inscripción</flux:button>
        </div>

        <flux:card>
            <x-registrations.table :registrations="$registrations" :show-create-action="false" />
        </flux:card>
    </section>
@endsection
