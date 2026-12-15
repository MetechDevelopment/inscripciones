@extends('layouts.app')

@section('content')
    <section class="space-y-6">
        <div class="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
            <div class="space-y-2">
                <flux:heading size="xl" level="1">Catálogo de productos</flux:heading>
                <flux:text>Consulta el catálogo y prepara nuevas ediciones de tus productos.</flux:text>
            </div>

            @if (Auth::user()->role === 'admin')
                <flux:button variant="primary" href="{{ route('products.create') }}" icon="plus">Crear producto</flux:button>
            @endif
        </div>

        <flux:card class="min-w-0">
            <livewire:products.table />
        </flux:card>
    </section>
@endsection
