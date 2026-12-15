<flux:table>
    <flux:table.columns>
        <flux:table.column>Producto</flux:table.column>
        <flux:table.column>Inscripciones</flux:table.column>
    </flux:table.columns>

    <flux:table.rows>
        @foreach ($products as $product)
            <flux:table.row wire:key="products-{{ $product->id }}">
                <flux:table.cell class="align-top">
                    <div class="space-y-1">
                        <flux:link :href="route('products.show', ['product' => $product] + $context)">{{ $product->name }}</flux:link>
                        <flux:badge color="blue" size="sm">{{ $product->mode }}</flux:badge>
                        <flux:link :href="route('products.create', ['duplicate' => $product->id])">Duplicar</flux:link>
                    </div>
                </flux:table.cell>

                <flux:table.cell class="align-top">
                    <div class="space-y-1">
                        <flux:text size="sm">Sin valorar: {{ $product->new_registrations_count }}</flux:text>
                        <flux:text size="sm">Aceptadas: {{ $product->registrations_accepted_count }}</flux:text>
                        <flux:text size="sm">Pagadas: {{ $product->registrations_paid_count }}</flux:text>
                        <flux:text size="sm">Sin pagar: {{ $product->registrations_pending_count }}</flux:text>
                    </div>
                </flux:table.cell>

            </flux:table.row>
        @endforeach
    </flux:table.rows>
</flux:table>
