@props(['invoices', 'editable' => false])

<div class="space-y-4">
    <flux:table>
        <flux:table.columns>
            <flux:table.column>Estado</flux:table.column>
            <flux:table.column>Pago</flux:table.column>
            <flux:table.column>Producto</flux:table.column>
            <flux:table.column>Usuario</flux:table.column>
            <flux:table.column class="hidden 2xl:table-cell">Facturación</flux:table.column>
            <flux:table.column class="hidden xl:table-cell">Fecha de compra</flux:table.column>
            <flux:table.column class="hidden 2xl:table-cell">Fecha de factura</flux:table.column>
            @if ($editable)
                <flux:table.column>Acciones</flux:table.column>
            @endif
        </flux:table.columns>

        <flux:table.rows>
            @foreach ($invoices as $invoice)
                @php
                    $statusColor = match ($invoice->checkout->status) {
                        'paid', 'verified' => 'green',
                        'pending', 'processing' => 'amber',
                        default => 'red',
                    };

                    $statusLabel =
                        in_array($invoice->checkout->status, ['paid', 'verified'], true)
                            ? 'Pagada'
                            : ($invoice->checkout->status === 'pending' || $invoice->checkout->status === 'processing'
                                ? 'Pendiente'
                                : 'Cancelada');
                @endphp

                <flux:table.row wire:key="invoice-{{ $invoice->id }}">
                    <flux:table.cell class="align-top">
                        <flux:badge color="{{ $statusColor }}">{{ $statusLabel }}</flux:badge>
                    </flux:table.cell>
                    <flux:table.cell class="align-top">
                        <div class="space-y-1">
                            <flux:text size="sm">{{ number_format((float) $invoice->checkout->amount, 2, ',', '.') }} EUR</flux:text>
                            <flux:badge color="blue" size="sm">
                                {{ $invoice->checkout->method == 'card' ? 'Tarjeta' : 'Transferencia' }} {{ $invoice->checkout->id }}
                            </flux:badge>
                            @if ($invoice->number)
                                <flux:text size="sm">
                                    Fctr.: <a class="underline" href="https://invoice.eventosue.com/{{ $invoice->number }}.pdf"
                                        target="_blank">{{ $invoice->number }}</a>
                                </flux:text>
                            @endif
                        </div>
                    </flux:table.cell>
                    <flux:table.cell class="align-top">
                        <div class="space-y-1">
                            @foreach ($invoice->checkout->products->groupBy('id') as $product)
                                <flux:text size="sm">
                                    {{ $invoice->checkout->productQuantity($product[0]->id) }} x {{ $product[0]->name }}
                                    ({{ strtoupper($product[0]->mode) }})
                                </flux:text>
                            @endforeach
                        </div>
                    </flux:table.cell>
                    <flux:table.cell class="align-top">
                        <div class="space-y-1">
                            <flux:heading size="sm">{{ $invoice->checkout->user->full_name }}</flux:heading>
                            <flux:text size="sm">{{ $invoice->checkout->user->email }}</flux:text>
                        </div>
                    </flux:table.cell>
                    <flux:table.cell class="hidden align-top 2xl:table-cell">
                        <div class="space-y-1">
                            <flux:text size="sm">{{ $invoice->address->name }}</flux:text>
                            <flux:text size="sm">{{ $invoice->address->tax_type }}: {{ $invoice->address->tax_id }}</flux:text>
                            <flux:text size="sm">{{ $invoice->address->full_address }}</flux:text>
                        </div>
                    </flux:table.cell>
                    <flux:table.cell class="hidden align-top xl:table-cell">
                        <flux:text size="sm">{{ $invoice->checkout->created_at->format('d-m-Y / H:i:s') }}</flux:text>
                    </flux:table.cell>
                    <flux:table.cell class="hidden align-top 2xl:table-cell">
                        <flux:text size="sm">{{ $invoice->billed_at ? $invoice->billed_at->format('d-m-Y / H:i:s') : '' }}</flux:text>
                    </flux:table.cell>
                    @if ($editable)
                        <flux:table.cell>
                            <flux:button size="sm" href="{{ route('invoices.edit', ['invoice' => $invoice]) }}">Editar</flux:button>
                        </flux:table.cell>
                    @endif
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>

</div>
