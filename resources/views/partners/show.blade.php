@extends('layouts.app')

@section('content')
    <section class="space-y-6">
        <div class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
            <div class="space-y-3">
                <flux:badge color="blue">Cabecera</flux:badge>
                @if ($partner->image)
                    <img src="{{ asset('storage/' . $partner->image) }}" alt="{{ $partner->name }}" class="h-16 w-auto rounded-xl object-contain">
                @else
                    <flux:heading size="xl" level="1">{{ $partner->name }}</flux:heading>
                @endif
            </div>

            <flux:button variant="primary" href="{{ route('partners.edit', ['partner' => $partner]) }}" icon="pencil-square">
                Editar
            </flux:button>
        </div>

        <flux:card class="space-y-4">
            <flux:heading size="lg">Productos</flux:heading>
            <x-products.table :products="$partner->products" />
        </flux:card>
    </section>
@endsection
