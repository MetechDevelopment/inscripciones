@extends('layouts.app')

@section('content')
    <section class="space-y-8">
        <flux:heading size="xl" level="1">Inicio · {{ $partner->name }}</flux:heading>
        <livewire:dashboard.products-table :partner="$partner" />

        <div class="grid items-start gap-6 xl:grid-cols-2">
            <flux:card body="inset" variant="soft" size="sm" class="min-w-0" aria-labelledby="dashboard-campaigns">
                <flux:card.header>
                    <flux:card.heading size="lg" level="2" id="dashboard-campaigns">Campañas activas</flux:card.heading>
                    <flux:card.actions>
                        <flux:badge color="zinc">{{ $campaigns->count() }}</flux:badge>
                    </flux:card.actions>
                </flux:card.header>

                @forelse ($campaigns as $campaign)
                    <flux:card.body class="space-y-2">
                        <flux:heading level="3" class="whitespace-normal">{{ $campaign->name }}</flux:heading>
                        <dl class="flex flex-wrap gap-x-6 gap-y-1 text-sm">
                            <div class="flex items-baseline gap-2">
                                <dt>
                                    <flux:text size="sm">Compras pagadas</flux:text>
                                </dt>
                                <dd class="font-semibold tabular-nums text-zinc-900 dark:text-white">{{ $campaign->paid_checkouts_count }}</dd>
                            </div>
                            <div class="flex items-baseline gap-2">
                                <dt>
                                    <flux:text size="sm">Ingresos</flux:text>
                                </dt>
                                <dd class="font-semibold tabular-nums text-zinc-900 dark:text-white">
                                    {{ number_format($campaign->paid_amount_total, 2, ',', '.') }} EUR</dd>
                            </div>
                        </dl>
                    </flux:card.body>
                @empty
                    <flux:card.body>
                        <flux:text>No hay campañas activas.</flux:text>
                    </flux:card.body>
                @endforelse
            </flux:card>

            <flux:card body="inset" variant="soft" class="min-w-0" aria-labelledby="dashboard-payments">
                <flux:card.header>
                    <flux:card.heading size="lg" level="2" id="dashboard-payments">Últimos pagos</flux:card.heading>
                    <flux:card.subheading>Hasta ocho facturas de campañas activas · {{ $dashboardStats['recent_revenue'] }} en total.
                    </flux:card.subheading>
                    <flux:card.actions>
                        <flux:badge color="zinc">{{ $invoices->count() }} registros</flux:badge>
                    </flux:card.actions>
                </flux:card.header>

                <flux:card.body>

                    @if ($invoices->isEmpty())
                        <div class="rounded-2xl border border-dashed border-zinc-300 p-6 text-center dark:border-zinc-700">
                            <flux:heading size="base">Todavía no hay pagos recientes</flux:heading>
                            <flux:text class="mt-2">En cuanto entren nuevas compras con pago confirmado aparecerán aquí.</flux:text>
                        </div>
                    @else
                        <flux:table bleed container:class="pb-2">
                            <flux:table.columns>
                                <flux:table.column>Usuario</flux:table.column>
                                <flux:table.column>Productos</flux:table.column>
                                <flux:table.column>Pago</flux:table.column>
                            </flux:table.columns>

                            <flux:table.rows>
                                @foreach ($invoices as $invoice)
                                    <flux:table.row>
                                        <flux:table.cell class="align-top">
                                            <div class="space-y-1">
                                                <flux:heading size="sm">{{ $invoice->checkout->user->full_name }}</flux:heading>
                                                <flux:text size="sm">{{ $invoice->checkout->user->email }}</flux:text>
                                                <flux:text size="sm">{{ $invoice->checkout->created_at->translatedFormat('d M Y · H:i') }}
                                                </flux:text>
                                            </div>
                                        </flux:table.cell>

                                        <flux:table.cell class="align-top">
                                            <div class="space-y-1">
                                                @foreach ($invoice->checkout->products->groupBy('id') as $productGroup)
                                                    <flux:text size="sm">
                                                        {{ $invoice->checkout->productQuantity($productGroup[0]->id) }} x {{ $productGroup[0]->name }}
                                                    </flux:text>
                                                @endforeach
                                            </div>
                                        </flux:table.cell>

                                        <flux:table.cell class="align-top">
                                            <div class="space-y-2">
                                                <flux:badge color="green">Pagada</flux:badge>
                                                <flux:text>{{ number_format((float) $invoice->checkout->amount, 2, ',', '.') }} EUR</flux:text>
                                                <flux:text size="sm">
                                                    {{ $invoice->checkout->method === 'card' ? 'Tarjeta' : 'Transferencia' }} ·
                                                    #{{ $invoice->checkout->id }}
                                                </flux:text>

                                                @if ($invoice->number)
                                                    <flux:button size="sm" variant="ghost"
                                                        href="https://invoice.eventosue.com/{{ $invoice->number }}.pdf" target="_blank">
                                                        Factura {{ $invoice->number }}
                                                    </flux:button>
                                                @endif
                                            </div>
                                        </flux:table.cell>
                                    </flux:table.row>
                                @endforeach
                            </flux:table.rows>
                        </flux:table>
                    @endif
                </flux:card.body>
            </flux:card>
        </div>

    </section>
@endsection
