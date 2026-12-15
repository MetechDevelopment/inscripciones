<flux:table>
    <flux:table.columns>
        <flux:table.column>Nombre</flux:table.column>
        <flux:table.column>Logo</flux:table.column>
        <flux:table.column class="text-right">Acciones</flux:table.column>
    </flux:table.columns>

    <flux:table.rows>
        @foreach ($partners as $partner)
            <flux:table.row>
                <flux:table.cell class="align-top">
                    <flux:heading size="sm">{{ $partner->name }}</flux:heading>
                </flux:table.cell>

                <flux:table.cell class="align-top">
                    @if ($partner->image)
                        <img src="{{ asset('storage/' . $partner->image) }}" alt="{{ $partner->name }}" class="h-12 w-auto rounded-lg object-contain">
                    @else
                        <flux:text size="sm">Sin logo</flux:text>
                    @endif
                </flux:table.cell>

                <flux:table.cell class="text-right align-top">
                    <flux:button size="sm" variant="subtle" href="{{ route('partners.show', ['partner' => $partner]) }}">
                        Ver
                    </flux:button>
                </flux:table.cell>
            </flux:table.row>
        @endforeach
    </flux:table.rows>
</flux:table>
