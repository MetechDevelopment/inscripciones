@php
    $partners = app(\App\Services\PartnerAccess::class)->entries(request());
    $currentPartner = $partners[request()->attributes->get('current_partner')?->slug] ?? null;
@endphp

@if (count($partners) > 1 && $currentPartner)
    <flux:dropdown position="bottom" align="start">
        <flux:sidebar.item as="button" type="button" icon="building-office-2" icon:trailing="chevron-up-down" tooltip="Cambiar cabecera" aria-label="Cambiar cabecera. Actual: {{ $currentPartner['name'] }}">
            {{ $currentPartner['name'] }}
        </flux:sidebar.item>

        <flux:menu>
            <flux:menu.heading>Cambiar cabecera</flux:menu.heading>
            @foreach ($partners as $partner)
                @if ($partner['slug'] === $currentPartner['slug'])
                    <flux:menu.item icon="check" disabled>{{ $partner['name'] }} · Actual</flux:menu.item>
                @else
                    <form method="POST" action="{{ route('partners.switch') }}">
                        @csrf
                        <input type="hidden" name="destination" value="{{ $partner['slug'] }}">
                        <flux:menu.item as="button" type="submit" icon="building-office-2">{{ $partner['name'] }}</flux:menu.item>
                    </form>
                @endif
            @endforeach
        </flux:menu>
    </flux:dropdown>
@endif
