@extends('layouts.app')

@section('content')
    <section class="space-y-8">
        <div class="space-y-2">
            <flux:badge color="blue">Financiero</flux:badge>
            <flux:heading size="xl" level="1">Productos activos</flux:heading>
            <flux:text>Visión operativa de productos en curso e inscripciones recientes.</flux:text>
        </div>

        <flux:card>
            <x-products.table :products="$products" />
        </flux:card>

        <div class="space-y-2">
            <flux:heading size="lg">Últimas inscripciones</flux:heading>
        </div>

        <flux:card>
            <x-registrations.table :registrations="$registrations" />
        </flux:card>
    </section>
@endsection
