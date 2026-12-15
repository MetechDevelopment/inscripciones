@extends('layouts.app')

@section('content')
    <section class="space-y-6">
        <div class="space-y-2">
            <flux:badge color="blue">Cabeceras</flux:badge>
            <flux:heading size="xl" level="1">Nueva Cabecera</flux:heading>
            <flux:text>Configura la identidad y los datos de pago de la cabecera.</flux:text>
        </div>

        <flux:card>
            <form action="{{ route('partners.store') }}" method="POST" enctype="multipart/form-data" class="space-y-8">
                @csrf

                <div class="grid gap-4 xl:grid-cols-2">
                    <flux:field>
                        <flux:label for="name">Nombre</flux:label>
                        <flux:input id="name" name="name" value="{{ old('name') }}" required autofocus />
                        <flux:error name="name" />
                    </flux:field>

                    <flux:field>
                        <flux:label for="image">Imagen (PNG)</flux:label>
                        <flux:input id="image" name="image" type="file" required />
                        <flux:error name="image" />
                    </flux:field>
                </div>

                <flux:field>
                    <flux:label for="url_payment">URL de pago</flux:label>
                    <flux:input id="url_payment" name="url_payment" value="{{ old('url_payment') }}" required />
                    <flux:error name="url_payment" />
                </flux:field>

                <div class="grid gap-4 2xl:grid-cols-12">
                    <flux:field class="2xl:col-span-3">
                        <flux:label for="corporation">Corporation</flux:label>
                        <flux:description>Id del comercio electrónico para el pago.</flux:description>
                        <flux:input id="corporation" name="corporation" value="{{ old('corporation') }}" placeholder="ej: 77" required />
                        <flux:error name="corporation" />
                    </flux:field>

                    <flux:field class="2xl:col-span-3">
                        <flux:label for="merchant_code">Merchant Code</flux:label>
                        <flux:description>Id del comercio electrónico para el pago.</flux:description>
                        <flux:input id="merchant_code" name="merchant_code" value="{{ old('merchant_code') }}" placeholder="ej: 055672454" required />
                        <flux:error name="merchant_code" />
                    </flux:field>

                    <flux:field class="2xl:col-span-6">
                        <flux:label for="merchant_key">Merchant Key</flux:label>
                        <flux:description>Clave del comercio electrónico para el pago.</flux:description>
                        <flux:input id="merchant_key" name="merchant_key" value="{{ old('merchant_key') }}"
                            placeholder="ej: RHLPeeZewAnW6qz0V77BFfWPIe4NOjKl" required />
                        <flux:error name="merchant_key" />
                    </flux:field>
                </div>

                <div class="flex justify-end">
                    <flux:button type="submit" variant="primary">Guardar</flux:button>
                </div>
            </form>
        </flux:card>
    </section>
@endsection
