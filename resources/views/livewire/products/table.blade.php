<div class="space-y-6">
    <div class="grid gap-4 lg:grid-cols-3">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" label="Buscar productos"
            placeholder="Nombre o código de producto" />

        <flux:select wire:model.live="partner" label="Cabecera">
            <flux:select.option value="">Todas las cabeceras</flux:select.option>
            @foreach ($partners as $partnerOption)
                <flux:select.option value="{{ $partnerOption->id }}">{{ $partnerOption->name }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="campaign" label="Campaña">
            <flux:select.option value="">Todas las campañas</flux:select.option>
            @foreach ($campaigns as $campaignOption)
                <flux:select.option value="{{ $campaignOption->id }}">{{ $campaignOption->name }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <flux:badge color="zinc">{{ $products->total() }} {{ $products->total() === 1 ? 'producto' : 'productos' }}</flux:badge>
            <flux:text size="sm">Más recientes primero · 20 por página</flux:text>
        </div>
        @if (trim($search) !== '' || $partner !== '' || $campaign !== '')
            <flux:button size="sm" variant="ghost" wire:click="clearFilters">Limpiar filtros</flux:button>
        @endif
    </div>

    <div wire:loading.delay wire:target="search,partner,campaign,clearFilters" role="status">
        <flux:text size="sm">Actualizando resultados…</flux:text>
    </div>

    @include('products._catalog-table')
</div>
