<div class="space-y-6">
    <div class="grid gap-4 lg:grid-cols-2">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" label="Buscar campañas"
            placeholder="Nombre de campaña o cabecera" />

        <flux:select wire:model.live="partner" label="Cabecera">
            <flux:select.option value="">Todas las cabeceras</flux:select.option>
            @foreach ($partners as $partnerOption)
                <flux:select.option value="{{ $partnerOption->id }}">{{ $partnerOption->name }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <flux:badge color="zinc">{{ $campaigns->total() }} {{ $campaigns->total() === 1 ? 'campaña' : 'campañas' }}</flux:badge>
            <flux:text size="sm">Más recientes primero · 20 por página</flux:text>
        </div>
        @if (trim($search) !== '' || $partner !== '')
            <flux:button size="sm" variant="ghost" wire:click="clearFilters">Limpiar filtros</flux:button>
        @endif
    </div>

    <div wire:loading.delay wire:target="search,partner,clearFilters" role="status">
        <flux:text size="sm">Actualizando resultados…</flux:text>
    </div>

    <x-campaigns.table :campaigns="$campaigns" :search="$search" :filtered="$partner !== ''" />
</div>
