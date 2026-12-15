@extends('layouts.public')

@section('content')
    <section class="mx-auto w-full max-w-5xl space-y-8 px-4 py-10">
        <div class="space-y-2">
            <flux:badge color="blue">Checkout</flux:badge>
            <flux:heading size="xl" level="1">
                Compra número: {{ $checkout->public_id }}<br>
                Importe {{ number_format((float) $checkout->amount, 2, ',', '.') }} EUR
            </flux:heading>
        </div>

        <flux:card class="space-y-4">
            <flux:heading size="lg">Productos</flux:heading>
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>Cantidad</flux:table.column>
                    <flux:table.column>Evento</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($checkout->products->groupBy('id') as $product)
                        @if (!empty($product[0]) && $product[0]->name && $product[0]->mode)
                            <flux:table.row>
                                <flux:table.cell>{{ $product->count() }}</flux:table.cell>
                                <flux:table.cell>{{ $product[0]->name }} {{ strtoupper($product[0]->mode) }}</flux:table.cell>
                            </flux:table.row>
                        @endif
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </flux:card>

        @if ($message = Session::get('message'))
            <flux:callout color="green" icon="check-circle">
                <p>{{ $message }}</p>
            </flux:callout>
        @endif

        <div class="grid gap-6 lg:grid-cols-2">
            <flux:card class="space-y-4">
                <div class="space-y-2 text-center">
                    <flux:heading size="lg">Mediante tarjeta de débito/crédito</flux:heading>
                    <img src="{{ asset('img/tarjetas.png') }}" alt="Tarjetas" class="mx-auto h-auto max-w-full">
                </div>
                <form method="POST" action="{{ route('checkouts.purchase', ['checkout' => $checkout, 't' => $checkout->token]) }}">
                    @csrf
                    <flux:button type="submit" variant="primary" class="w-full">
                        Pagar con tarjeta
                    </flux:button>
                </form>
            </flux:card>

            @if ($checkout->campaign->partner->slug !== 'marca' && $checkout->campaign->partner->slug !== 'grupogmp')
                @if (($checkout->amount > 99 && $checkout->campaign->partner->slug !== 'telva') || $checkout->amount > 999)
                    <flux:card class="space-y-4">
                        <div class="space-y-2 text-center">
                            <flux:heading size="lg">Mediante transferencia</flux:heading>
                        </div>
                        <flux:button id="transfer_payment" variant="subtle"
                            href="{{ route('tpv.return', ['checkout' => $checkout, 'method' => 'transfer', 't' => $checkout->token]) }}" class="w-full">
                            Pagar por transferencia
                        </flux:button>
                    </flux:card>
                @endif
            @endif
        </div>
    </section>
@endsection

@if (isset($checkout))
    @include('partials.' . $checkout->campaign->partner->client->slug . '.payment')
@endif
