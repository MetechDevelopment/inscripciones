<flux:card class="space-y-5">
    <div class="flex flex-col gap-3 xl:flex-row xl:items-center xl:justify-between">
        <flux:radio.group wire:model.live="section" variant="segmented" aria-label="Estado de facturación" class="max-w-full flex-wrap">
            <flux:radio value="pending" label="Pendientes ({{ $counts['pending'] }})" />
            <flux:radio value="sent" label="Enviadas a facturar ({{ $counts['sent'] }})" />
            <flux:radio value="billed" label="Facturadas ({{ $counts['billed'] }})" />
        </flux:radio.group>
    </div>

    @if ($section === 'pending')
        <div class="flex flex-wrap items-center gap-3">
            <flux:modal.trigger name="import-invoices">
                <flux:button type="button" icon="arrow-up-tray">Importar facturas</flux:button>
            </flux:modal.trigger>
            <div class="flex flex-wrap items-center gap-3">
                @if ($batchCount)
                    <flux:modal.trigger name="billing-batch">
                        <flux:button variant="primary" icon="arrow-down-tray">Generar lote de facturación</flux:button>
                    </flux:modal.trigger>
                    <flux:modal name="billing-batch" class="space-y-4">
                        <flux:heading size="lg">Generar lote de facturación</flux:heading>
                        <flux:text>Se incluirán {{ $batchCount }} facturas de todas las cabeceras UE, con independencia de los filtros de pantalla. Se registrará la fecha y pasarán a «Enviadas a facturar».</flux:text>
                        <form data-billing-batch method="POST" action="{{ route('invoices.export') }}" class="flex justify-end gap-2">
                            @csrf
                            <input type="hidden" name="batch" value="{{ $batchSignature }}">
                            <flux:modal.close><flux:button type="button">Cancelar</flux:button></flux:modal.close>
                            <flux:button type="submit" variant="primary">Generar y descargar</flux:button>
                        </form>
                    </flux:modal>
                    <flux:text size="sm">Todas las cabeceras UE, sin aplicar los filtros de pantalla.</flux:text>
                @endif
            </div>
        </div>
    @endif

    <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_10rem] sm:items-end">
        <flux:input type="search" wire:model.live.debounce.300ms="search" label="Buscar facturas"
            icon="magnifying-glass" placeholder="Producto, usuario, correo o número" />
        <flux:select wire:model.live="perPage" label="Filas por página">
            <flux:select.option value="25">25</flux:select.option>
            <flux:select.option value="50">50</flux:select.option>
            <flux:select.option value="100">100</flux:select.option>
        </flux:select>
    </div>

    <x-invoices.table :invoices="$invoices->getCollection()" :editable="$section === 'pending'" />

    @if ($invoices->isEmpty())
        <flux:text>{{ $section === 'pending' && $search === '' ? 'Ninguna compra pendiente de facturar en estos momentos.' : 'No hay facturas que coincidan con la búsqueda.' }}</flux:text>
    @endif

    <flux:pagination :paginator="$invoices" />
</flux:card>
