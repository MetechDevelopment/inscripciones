@extends('layouts.app')

@section('content')
    <section class="space-y-6">
        <div class="space-y-2">
            <flux:badge color="blue">Campañas</flux:badge>
            <flux:heading size="xl" level="1">Editar Campaña</flux:heading>
            <flux:text>Ajusta nombre, creatividades y cabecera asignada.</flux:text>
        </div>

        <flux:card>
            <form action="{{ route('campaigns.update', ['campaign' => $campaign]) }}" method="POST" enctype="multipart/form-data" class="space-y-8">
                @method('PUT')
                @csrf

                @include('campaigns._fields')

                <x-public-identifiers :identifiers="['Campaña' => $campaign->public_id]" />

                <flux:separator />

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-wrap gap-2">
                        @if (!$campaign->products()->count())
                            <flux:modal.trigger name="delete-campaign">
                                <flux:button type="button" variant="outline" color="red">Eliminar</flux:button>
                            </flux:modal.trigger>
                        @endif

                        <flux:button href="{{ route('campaigns.create', ['duplicate' => $campaign->id]) }}">Duplicar</flux:button>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <flux:button :href="route('campaigns.index')">Cancelar</flux:button>
                        <flux:button type="submit" variant="primary">Guardar cambios</flux:button>
                    </div>
                </div>
            </form>
        </flux:card>

        @if (auth()->user()->role === 'superadmin')
            <flux:card class="space-y-4">
                <flux:heading size="lg">Token de inscripción</flux:heading>
                <flux:text>Autoriza únicamente los productos de esta campaña. No caduca y solo se muestra al generarlo o renovarlo.</flux:text>

                @if ($registrationToken)
                    <flux:callout color="amber">Copia el token ahora y guárdalo de forma segura. No podrás consultarlo de nuevo. No lo incluyas en JavaScript público.</flux:callout>
                    <flux:input label="Token generado" :value="$registrationToken" readonly copyable autocomplete="off" />
                @elseif (!$campaign->registration_token_hash)
                    <flux:callout color="amber">Esta campaña todavía no tiene token. Genera uno para permitir nuevas inscripciones mediante la API.</flux:callout>
                @else
                    <flux:text>El token actual está protegido y no se puede recuperar. Si no lo conservas, tendrás que renovarlo.</flux:text>
                @endif

                <flux:modal.trigger name="renew-campaign-token">
                    <flux:button type="button">{{ $campaign->registration_token_hash ? 'Renovar token' : 'Generar token' }}</flux:button>
                </flux:modal.trigger>
            </flux:card>

            <flux:modal name="renew-campaign-token">
                <div class="space-y-4">
                    <flux:heading size="lg">{{ $campaign->registration_token_hash ? 'Renovar token de campaña' : 'Generar token de campaña' }}</flux:heading>
                    <flux:text>El token anterior dejará de funcionar para todos los productos de esta campaña. Actualiza todas sus integraciones con el nuevo token.</flux:text>
                    <form action="{{ route('campaigns.token', $campaign) }}" method="POST">
                        @csrf
                        <flux:button type="submit" variant="primary">Confirmar y generar token</flux:button>
                    </form>
                </div>
            </flux:modal>
        @endif
    </section>

    @if (!$campaign->products()->count())
        <flux:modal name="delete-campaign">
            <div class="space-y-4">
                <flux:heading size="lg">Eliminar campaña</flux:heading>
                <flux:text>¿Seguro que quieres eliminar la campaña "{{ $campaign->name }}"?</flux:text>

                <form action="{{ route('campaigns.destroy', ['campaign' => $campaign]) }}" method="POST" class="flex flex-wrap justify-end gap-2">
                    @csrf
                    @method('delete')
                    <flux:modal.close><flux:button type="button">Cancelar</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="danger">Eliminar</flux:button>
                </form>
            </div>
        </flux:modal>
    @endif
@endsection
