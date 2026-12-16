@extends('layouts.app')

@section('content')
    @php
        $listContext = request()->only('from', 'search', 'campaign', 'list_mode', 'list_page', 'catalog_partner', 'catalog_campaign', 'catalog_page');
        $fromDashboard = request('from') === 'inicio';
        $listUrl = $fromDashboard
            ? route('dashboard', request()->only('search', 'campaign') + ['mode' => request('list_mode'), 'page' => request('list_page', 1)])
            : route('products.index', request()->only('search') + [
                'partner' => request('catalog_partner') === 'all' ? '' : request('catalog_partner'),
                'campaign' => request('catalog_campaign'),
                'page' => request('catalog_page', 1),
            ]);
    @endphp
    <section class="space-y-6">
        <flux:link :href="$listUrl">{{ $fromDashboard ? 'Volver a inicio' : 'Volver a productos' }}</flux:link>
        <div class="space-y-2">
            <flux:badge color="blue">Productos</flux:badge>
            <flux:heading size="xl" level="1">Editar Producto</flux:heading>
            <flux:text>Ajusta datos comerciales y calendario operativo del producto.</flux:text>
        </div>

        <flux:card>
            <form action="{{ route('products.update', ['product' => $product] + $listContext) }}" method="POST" enctype="multipart/form-data" class="space-y-8">
                @method('PUT')
                @csrf

                @include('products._fields', ['editing' => true])

                <flux:separator />

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-wrap gap-2">
                        @if (!$product->registrations()->count())
                            <flux:modal.trigger name="delete-product">
                                <flux:button type="button" variant="outline" color="red">Eliminar</flux:button>
                            </flux:modal.trigger>
                        @endif

                        <flux:button href="{{ route('products.create', ['duplicate' => $product->id]) }}">Duplicar</flux:button>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <flux:button :href="$listUrl">Cancelar</flux:button>
                        <flux:button type="submit" variant="primary">Guardar cambios</flux:button>
                    </div>
                </div>
            </form>
        </flux:card>
    </section>

    @if (!$product->registrations()->count())
        <flux:modal name="delete-product">
            <div class="space-y-4">
                <flux:heading size="lg">Eliminar producto</flux:heading>
                <flux:text>¿Seguro que quieres eliminar el producto "{{ $product->name }}"?</flux:text>

                <form action="{{ route('products.destroy', ['product' => $product]) }}" method="POST" class="flex flex-wrap justify-end gap-2">
                    @csrf
                    @method('delete')
                    <flux:modal.close><flux:button type="button">Cancelar</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="danger">Eliminar</flux:button>
                </form>
            </div>
        </flux:modal>
    @endif
@endsection
