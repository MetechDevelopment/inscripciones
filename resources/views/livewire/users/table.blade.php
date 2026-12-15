<div class="space-y-4">
    <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" label="Buscar"
        placeholder="Nombre, email, DNI, teléfono, empresa o cargo" />

    <x-users.table :users="$users" :context="['search' => $search, 'page' => $users->currentPage(), 'role' => $role]" />

    @if ($users->isEmpty())
        <flux:text>No se encontraron usuarios.</flux:text>
    @endif
</div>
