@extends('layouts.app')

@section('content')
    <section class="space-y-8">
        <flux:heading size="xl" level="1">Facturación</flux:heading>

        @if (session()->has('success'))
            <flux:callout color="green" icon="check-circle">{!! session()->get('success') !!}</flux:callout>
        @endif
        @if (session()->has('warning'))
            <flux:callout color="amber">{{ session('warning') }}</flux:callout>
        @endif
        @if (session()->has('danger'))
            <flux:callout color="red" icon="exclamation-triangle">{!! session()->get('danger') !!}</flux:callout>
        @endif

        <div class="max-w-sm">
            <flux:field>
                <flux:label for="campaign-filter">Filtrar por campaña</flux:label>
                <flux:select id="campaign-filter"
                    onchange="const url = new URL(location.href); if (this.value === '0') url.searchParams.delete('campaign'); else url.searchParams.set('campaign', this.value); ['pending-page','sent-page','billed-page'].forEach(key => url.searchParams.delete(key)); location.assign(url)">
                    <flux:select.option value="0" :selected="(string) $campaignId === '0' || $campaignId === null">Todas las campañas</flux:select.option>
                    @foreach ($campaigns as $campaign)
                        <flux:select.option value="{{ $campaign->id }}" :selected="(string) $campaign->id === (string) $campaignId">{{ $campaign->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </flux:field>
        </div>

        <livewire:invoices.table :campaign-id="$campaignId" />

    </section>

    <flux:modal name="import-invoices">
        <div class="space-y-4">
            <flux:heading size="lg">Importar facturas</flux:heading>
            <form id="importForm" method="POST" action="{{ route('invoices.import') }}" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <flux:field>
                    <flux:label for="importBills">Archivo CSV</flux:label>
                    <flux:input id="importBills" name="import" type="file" />
                </flux:field>
            </form>
            <div class="flex justify-end">
                <flux:button type="submit" form="importForm" variant="primary">Importar</flux:button>
            </div>
        </div>
    </flux:modal>
@endsection
