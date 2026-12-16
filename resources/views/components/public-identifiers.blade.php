@props(['identifiers'])

<flux:dropdown>
    <flux:button type="button" size="sm" variant="filled" icon="identification" icon:trailing="chevron-down">
        Identificadores públicos
    </flux:button>

    <flux:popover class="w-80 max-w-[calc(100vw-2rem)] space-y-3">
        @foreach ($identifiers as $label => $value)
            <flux:input wire:key="public-id-{{ $value }}" :label="$label . ' (ULID)'" :value="$value" readonly copyable
                input:class="font-mono" />
        @endforeach
    </flux:popover>
</flux:dropdown>
