<div class="table-responsive">
    <table class="table " {{ $toggle ? 'data-toggle=table' : '' }} data-search="true" data-locale="es_ES"
        data-pagination="true" data-page-size="50" data-page-list="[50, 100, all]">
        <thead>
            <tr>
                <th data-field="status" data-sortable="false" data-visible="false">Status</th>
                <th data-field="payment" data-sortable="false">Pago</th>
                <th data-field="product" data-sortable="true">Producto</th>
                <th data-field="user" data-sortable="true">Usuario</th>
                <th data-field="invoice" data-sortable="false">Facturación</th>
                <th data-field="created_at" data-sortable="true">Fecha de compra</th>
                <th data-field="billed_at" data-sortable="true">Fecha de factura</th>
                @if ($editable)
                    <th data-field="actions" data-sortable="false">Acciones</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($invoices as $invoice)
                <tr
                    class="{{ in_array($invoice->checkout->status, ['paid', 'verified'], true) ? 'table-success' : ($invoice->checkout->status === 'pending' || $invoice->checkout->status === 'processing' ? 'table-warning' : 'table-danger') }}">
                    <td>
                        {{ in_array($invoice->checkout->status, ['paid', 'verified'], true) ? 'Pagada' : ($invoice->checkout->status === 'pending' || $invoice->checkout->status === 'processing' ? 'Pendiente' : 'Cancelada') }}
                    </td>
                    <td>
                        {{ $invoice->checkout->amount }} €<br>
                        <span
                            class="badge badge-info">{{ $invoice->checkout->method == 'card' ? 'Tarjeta' : 'Transferencia' }}
                            {{ $invoice->checkout->id }}</span><br>
                        {!! $invoice->number
                            ? '<small class="text-info">Fctr.:</small> <a href="https://invoice.eventosue.com/' .
                                $invoice->number .
                                '.pdf" target="_blank">' .
                                $invoice->number .
                                '</a>'
                            : '' !!}
                    </td>
                    <td>
                        @foreach ($invoice->checkout->products->groupBy('id') as $product)
                            <span class="text-info">{{ $invoice->checkout->productQuantity($product[0]->id) }} x</span>
                            {{ $product[0]->name }} <span class="text-uppercase">{{ $product[0]->mode }}</span><br>
                        @endforeach
                    </td>
                    <td>
                        {{ $invoice->checkout->user->full_name }}<br>
                        <a
                            href="mailto:{{ $invoice->checkout->user->email }}">{{ $invoice->checkout->user->email }}</a>
                    </td>
                    <td>
                        {{ $invoice->address->name }}<br>
                        {{ $invoice->address->tax_type }}: {{ $invoice->address->tax_id }}<br>
                        {{ $invoice->address->full_address }}
                    </td>
                    <td>{{ $invoice->checkout->created_at->format('d-m-Y / H:i:s') }}</td>
                    <td>{{ $invoice->billed_at ? $invoice->billed_at->format('d-m-Y / H:i:s') : '' }}</td>
                    @if ($editable)
                        <td>
                            <a class="btn btn-sm btn-primary" href="{{ route('invoices.edit', ['invoice' => $invoice]) }}">
                                Editar <i class="lni lni-pencil"></i>
                            </a>
                        </td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
