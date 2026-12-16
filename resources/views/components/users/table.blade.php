<flux:table>
    <flux:table.columns>
        <flux:table.column>Usuario</flux:table.column>
        <flux:table.column class="hidden 2xl:table-cell">DNI</flux:table.column>
        <flux:table.column class="hidden xl:table-cell">Teléfono</flux:table.column>
        <flux:table.column class="hidden md:table-cell">Empresa</flux:table.column>
        <flux:table.column class="hidden 2xl:table-cell">Cargo</flux:table.column>
    </flux:table.columns>

    <flux:table.rows>
        @foreach ($users as $user)
            <flux:table.row wire:key="users-{{ $user->id }}">
                <flux:table.cell class="align-top whitespace-normal">
                    <flux:link class="font-medium wrap-anywhere" :href="route('users.show', ['user' => $user] + $context)">{{ $user->full_name }}</flux:link>
                    <flux:text size="sm" class="wrap-anywhere">{{ $user->email }}</flux:text>
                </flux:table.cell>

                <flux:table.cell class="hidden align-top 2xl:table-cell">
                    <flux:text size="sm">{{ $user->tax_id ?: '-' }}</flux:text>
                </flux:table.cell>

                <flux:table.cell class="hidden align-top xl:table-cell">
                    <flux:text size="sm">{{ $user->phone ?: '-' }}</flux:text>
                </flux:table.cell>

                <flux:table.cell class="hidden align-top md:table-cell">
                    <flux:text size="sm">{{ $user->company ?: '-' }}</flux:text>
                </flux:table.cell>

                <flux:table.cell class="hidden align-top 2xl:table-cell">
                    <flux:text size="sm">{{ $user->position ?: '-' }}</flux:text>
                </flux:table.cell>

            </flux:table.row>
        @endforeach
    </flux:table.rows>
</flux:table>

@if ($users instanceof \Illuminate\Pagination\LengthAwarePaginator)
    <div class="mt-4">
        {{ $users->withQueryString()->links() }}
    </div>
@endif
