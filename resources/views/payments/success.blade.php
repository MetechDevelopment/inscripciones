@extends('layouts.public')

@section('content')
    <section class="mx-auto w-full max-w-3xl px-4 py-10">
        <flux:card class="space-y-6">
            <div class="space-y-2">
                <flux:badge color="green">Pago completado</flux:badge>
                <flux:heading size="xl" level="1">
                    Compra número: {{ $checkout->public_id }}<br>
                    Importe {{ number_format((float) $checkout->amount, 2, ',', '.') }} EUR
                </flux:heading>
            </div>

            <div class="space-y-3">
                <flux:heading size="lg">Productos</flux:heading>
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>Cantidad</flux:table.column>
                        <flux:table.column>Evento</flux:table.column>
                    </flux:table.columns>

                    <flux:table.rows>
                        @foreach ($checkout->products->groupBy('id') as $product)
                            <flux:table.row>
                                <flux:table.cell>{{ $product->count() }}</flux:table.cell>
                                <flux:table.cell>{{ $product[0]->name }} {{ strtoupper($product[0]->mode) }}</flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            </div>

            @if ($checkout->method != 'card' && $checkout->amount > 0)
                <flux:callout color="green" icon="check-circle">
                    Registro realizado correctamente.<br>
                    En breve le llegará un email con las indicaciones para poder completar el pago mediante transferencia bancaria.
                </flux:callout>
            @else
                <flux:callout color="green" icon="check-circle">
                    Compra realizada correctamente.<br>
                    En unos instantes recibirá un email con los detalles de la misma.
                </flux:callout>
            @endif

            <div class="flex justify-center">
                <flux:button variant="subtle" href="{{ $checkout->campaign->url }}">
                    Volver a la web del evento
                </flux:button>
            </div>
        </flux:card>
    </section>
@endsection

@if (isset($checkout))
    @include('partials.' . $checkout->campaign->partner->client->slug . '.success')
@endif
