@extends('layouts.app')

@section('content')
    <section class="space-y-6">
        <div class="space-y-2">
            <flux:badge color="blue">Campañas</flux:badge>
            <flux:heading size="xl" level="1">{{ $campaign ? 'Duplicar Campaña' : 'Nueva Campaña' }}</flux:heading>
            <flux:text>{{ $campaign ? 'Revisa los datos antes de guardar una campaña nueva. No se copiarán sus productos.' : 'Prepara una campaña con su identidad visual, correo y cabecera asociada.' }}</flux:text>
        </div>

        <flux:card>
            <form action="{{ route('campaigns.store') }}" method="POST" enctype="multipart/form-data" class="space-y-8">
                @csrf
                @if ($campaign)
                    <input type="hidden" name="source_campaign_id" value="{{ $campaign->id }}">
                @endif

                @include('campaigns._fields')

                <div class="flex items-center justify-end gap-3">
                    <flux:button href="{{ route('campaigns.index') }}">Cancelar</flux:button>
                    <flux:button type="submit" variant="primary">{{ $campaign ? 'Guardar copia' : 'Guardar' }}</flux:button>
                </div>
            </form>
        </flux:card>
    </section>
@endsection
