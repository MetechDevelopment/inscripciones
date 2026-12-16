@props(['identifiers'])

<flux:accordion>
    <flux:accordion.item>
        <flux:accordion.heading>Identificadores públicos</flux:accordion.heading>
        <flux:accordion.content>
            <div class="space-y-4">
                @foreach ($identifiers as $label => $value)
                    <flux:input wire:key="public-id-{{ $value }}" :label="$label . ' (ULID)'" :value="$value" readonly copyable
                        input:class="font-mono" />
                @endforeach
            </div>
        </flux:accordion.content>
    </flux:accordion.item>
</flux:accordion>
