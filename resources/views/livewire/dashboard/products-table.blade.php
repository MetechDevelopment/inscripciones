<flux:card body="inset" variant="soft" class="min-w-0" aria-labelledby="dashboard-products">
    <flux:card.header>
        <flux:card.heading size="lg" level="2" id="dashboard-products">Productos no finalizados</flux:card.heading>
        <flux:card.subheading>Inscripciones y estado de los productos de tus campañas.</flux:card.subheading>
        <flux:card.actions>
            <flux:badge color="zinc">{{ $products->total() }} productos</flux:badge>
        </flux:card.actions>
    </flux:card.header>

    <flux:card.body class="space-y-6">
        <div class="grid gap-4 md:grid-cols-2">
            <flux:input wire:model.live.debounce.300ms="search" :loading="false" icon="magnifying-glass" label="Buscar"
                placeholder="Nombre del producto o campaña" />

            <flux:select wire:model.live="campaign" label="Campaña" variant="listbox" searchable>
                <flux:select.option value="">Todas las campañas</flux:select.option>

                @foreach ($campaigns as $campaignOption)
                    <flux:select.option value="{{ $campaignOption->id }}">{{ $campaignOption->name }}</flux:select.option>
                @endforeach
            </flux:select>

            @if ($search || $campaign)
                <div class="md:col-span-2">
                    <flux:button wire:click="clearFilters" size="sm" icon="x-mark">Limpiar filtros</flux:button>
                </div>
            @endif
        </div>

        @if ($products->count() === 0)
            <div class="py-8 text-center">
                <flux:heading size="base">
                    {{ $search || $campaign ? 'Ningún producto coincide con los filtros.' : 'Todavía no hay productos no finalizados.' }}</flux:heading>
            </div>
        @else
            @php
                $context = array_filter(['from' => 'inicio', 'search' => $search, 'campaign' => $campaign, 'list_page' => $products->currentPage()]);
            @endphp
            <flux:table bleed container:class="pb-2" :paginate="$products">
                <flux:table.columns>
                    <flux:table.column>Producto</flux:table.column>
                    <flux:table.column>Finaliza</flux:table.column>
                    <flux:table.column>Inscripciones</flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @foreach ($products as $product)
                        <flux:table.row wire:key="dashboard-product-{{ $product->id }}">
                            <flux:table.cell class="align-top">
                                <div class="max-w-52 space-y-2 whitespace-normal sm:max-w-none">
                                    <flux:link class="font-medium wrap-anywhere" :href="route('products.show', ['product' => $product] + $context)">{{ $product->name }}</flux:link>
                                    <flux:text size="sm">{{ $product->campaign->name }}</flux:text>
                                    <flux:badge size="sm" :color="$product->status === 'active' ? 'green' : 'zinc'">{{ $product->status === 'active' ? 'Inscripciones API activas' : 'Inscripciones API desactivadas' }}</flux:badge>
                                </div>
                            </flux:table.cell>

                            <flux:table.cell class="align-top">
                                <div class="space-y-2">
                                    <flux:text size="sm">{{ $product->end_date->translatedFormat('d M Y · H:i') }}</flux:text>
                                    @if ((float) $product->price > 0)
                                        <flux:badge color="cyan" size="sm">{{ number_format((float) $product->price, 2, ',', '.') }} EUR
                                        </flux:badge>
                                    @endif
                                </div>
                            </flux:table.cell>

                            <flux:table.cell class="align-top">
                                <div class="grid gap-2 sm:grid-cols-2">
                                    <flux:text size="sm">Aceptadas: {{ $product->accepted_registrations_count }}</flux:text>
                                    <flux:text size="sm">Pagadas: {{ $product->paid_registrations_count }}</flux:text>
                                    <flux:text size="sm">Sin pagar: {{ $product->pending_registrations_count }}</flux:text>
                                </div>
                                <flux:button class="mt-2" size="sm" icon:trailing="arrow-right" :href="route('products.show', ['product' => $product, 'status' => 'new'] + $context)">
                                    Sin valorar: {{ $product->new_registrations_count }}
                                </flux:button>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
    </flux:card.body>
</flux:card>
