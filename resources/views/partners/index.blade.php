@extends('layouts.app')

@section('content')
    <section class="space-y-6">
        <div class="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
            <div class="space-y-2">

                <flux:heading size="xl" level="1">Cabeceras</flux:heading>

            </div>

            <flux:button variant="primary" href="{{ route('partners.create') }}" icon="plus">Crear cabecera</flux:button>
        </div>

        <flux:card>
            <x-partners.table :partners="$partners" />
        </flux:card>
    </section>
@endsection
