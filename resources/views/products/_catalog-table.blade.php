<flux:table bleed container:class="pb-2" :paginate="$products">
    <flux:table.columns>
        <flux:table.column>Producto</flux:table.column>
        <flux:table.column>Campaña</flux:table.column>
        <flux:table.column>Fecha de inicio</flux:table.column>
        <flux:table.column>Precio</flux:table.column>
        <flux:table.column align="end">Acciones</flux:table.column>
    </flux:table.columns>

    @php
        $context = [
            'search' => $search,
            'catalog_partner' => $partner === '' ? 'all' : $partner,
            'catalog_campaign' => $campaign,
            'catalog_page' => $products->currentPage(),
        ];
    @endphp
    <flux:table.rows>
        @forelse ($products as $product)
            <flux:table.row wire:key="catalog-product-{{ $product->id }}">
                <flux:table.cell class="align-middle">
                    <div class="max-w-72 space-y-1 whitespace-normal">
                        <flux:link :href="route('products.show', ['product' => $product] + $context)">{{ $product->name }}</flux:link>
                        <flux:text size="sm">{{ $product->product_id }}</flux:text>
                        <flux:badge size="sm" :color="$product->status === 'active' ? 'green' : 'zinc'">{{ $product->status === 'active' ? 'Inscripciones API activas' : 'Inscripciones API desactivadas' }}</flux:badge>
                    </div>
                </flux:table.cell>
                <flux:table.cell class="align-middle">
                    <div class="max-w-60 space-y-1 whitespace-normal">
                        <flux:text size="sm">{{ $product->campaign->name }}</flux:text>
                        <flux:text size="sm">{{ $product->campaign->partner->name }}</flux:text>
                    </div>
                </flux:table.cell>
                <flux:table.cell class="align-middle">
                    <div class="space-y-1">
                        <flux:text size="sm">{{ $product->start_date->format('d/m/Y') }}</flux:text>
                        <flux:text size="sm">{{ $product->start_date->format('H:i') }}</flux:text>
                    </div>
                </flux:table.cell>
                <flux:table.cell class="align-middle">
                    @if ((float) $product->price > 0)
                        <flux:text size="sm">{{ number_format((float) $product->price, 2, ',', '.') }} €</flux:text>
                    @else
                        <flux:badge size="sm" color="zinc">Gratuito</flux:badge>
                    @endif
                </flux:table.cell>
                <flux:table.cell align="end" class="align-middle">
                    <div class="flex items-center justify-end gap-2">
                        <flux:button size="sm" variant="ghost" :href="route('products.edit', ['product' => $product] + $context)"
                            aria-label="Editar producto {{ $product->name }}">Editar</flux:button>
                        <flux:button size="sm" variant="subtle" :href="route('products.create', ['duplicate' => $product->id])"
                            aria-label="Duplicar producto {{ $product->name }}">Duplicar</flux:button>
                    </div>
                </flux:table.cell>
            </flux:table.row>
        @empty
            <flux:table.row>
                <flux:table.cell colspan="5">
                    <div class="space-y-2 py-10 text-center">
                        <flux:heading size="base">No se encontraron productos.</flux:heading>
                        <flux:text>{{ trim($search) !== '' || $partner !== '' || $campaign !== '' ? 'Prueba con otros filtros o limpia la búsqueda.' : 'Los productos que crees aparecerán aquí.' }}</flux:text>
                    </div>
                </flux:table.cell>
            </flux:table.row>
        @endforelse
    </flux:table.rows>
</flux:table>
