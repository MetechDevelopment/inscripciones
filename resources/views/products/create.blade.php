@extends('layouts.app')

@section('content')
    <section class="space-y-6">
        <div class="space-y-2">
            <flux:badge color="blue">Productos</flux:badge>
            <flux:heading size="xl" level="1">{{ $product ? 'Duplicar Producto' : 'Nuevo Producto' }}</flux:heading>
            <flux:text>{{ $product ? 'Revisa los datos antes de guardar un producto nuevo. El original no se modificará.' : 'Configura catálogo, agenda y reglas iniciales de inscripción.' }}</flux:text>
        </div>

        @include('products._campaign-token-notice')

        <flux:card>
            <form action="{{ route('products.store') }}" method="POST" enctype="multipart/form-data" class="space-y-8">
                @csrf

                @include('products._fields', ['editing' => false])

                <div class="flex items-center justify-end gap-3">
                    <flux:button href="{{ route('products.index') }}">Cancelar</flux:button>
                    <flux:button type="submit" variant="primary">{{ $product ? 'Guardar copia' : 'Guardar' }}</flux:button>
                </div>
            </form>
        </flux:card>
    </section>
@endsection
