@props(['campaigns', 'search' => '', 'filtered' => false])

<flux:table bleed container:class="pb-2" :paginate="$campaigns">
    <flux:table.columns>
        <flux:table.column>Campaña</flux:table.column>
        <flux:table.column>Cabecera</flux:table.column>
        <flux:table.column align="end">Acciones</flux:table.column>
    </flux:table.columns>

    <flux:table.rows>
        @forelse ($campaigns as $campaign)
            <flux:table.row wire:key="campaigns-{{ $campaign->id }}">
                <flux:table.cell class="align-middle">
                    <div class="flex items-center gap-4">
                        @if ($campaign->image)
                            <img src="{{ asset('storage/' . $campaign->image) }}" alt="" loading="lazy"
                                class="h-12 w-20 shrink-0 rounded-lg object-contain">
                        @else
                            <div class="flex h-12 w-20 shrink-0 items-center justify-center rounded-lg bg-zinc-100 dark:bg-zinc-800">
                                <flux:text size="sm">Sin imagen</flux:text>
                            </div>
                        @endif
                        <div class="max-w-72 space-y-1 whitespace-normal">
                            <flux:link :href="route('campaigns.edit', ['campaign' => $campaign])">{{ $campaign->name }}</flux:link>
                            <flux:text size="sm">{{ $campaign->short_name }}</flux:text>
                        </div>
                    </div>
                </flux:table.cell>
                <flux:table.cell class="align-middle">
                    <flux:badge color="zinc" size="sm">{{ $campaign->partner->name }}</flux:badge>
                </flux:table.cell>
                <flux:table.cell align="end" class="align-middle">
                    <div class="flex items-center justify-end gap-2">
                        <flux:button size="sm" variant="ghost" :href="route('campaigns.edit', ['campaign' => $campaign])"
                            aria-label="Editar campaña {{ $campaign->name }}">Editar</flux:button>
                        <flux:button size="sm" variant="subtle" :href="route('campaigns.create', ['duplicate' => $campaign->id])"
                            aria-label="Duplicar campaña {{ $campaign->name }}">Duplicar</flux:button>
                    </div>
                </flux:table.cell>
            </flux:table.row>
        @empty
            <flux:table.row>
                <flux:table.cell colspan="3">
                    <div class="space-y-2 py-10 text-center">
                        <flux:heading size="base">No se encontraron campañas.</flux:heading>
                        <flux:text>{{ trim($search) !== '' || $filtered ? 'Prueba con otros filtros o limpia la búsqueda.' : 'Las campañas que crees aparecerán aquí.' }}</flux:text>
                    </div>
                </flux:table.cell>
            </flux:table.row>
        @endforelse
    </flux:table.rows>
</flux:table>
