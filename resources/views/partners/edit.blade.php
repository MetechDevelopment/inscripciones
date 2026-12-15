@extends('layouts.app')

@section('content')
    <section class="space-y-6">
        <div class="space-y-2">
            <flux:badge color="blue">Cabeceras</flux:badge>
            <flux:heading size="xl" level="1">Editar Cabecera</flux:heading>
            <flux:text>Actualiza la configuración comercial y técnica de la cabecera.</flux:text>
        </div>

        <flux:card>
            <form action="{{ route('partners.update', ['partner' => $partner]) }}" method="POST" enctype="multipart/form-data" class="space-y-8">
                @method('PUT')
                @csrf

                <div class="grid gap-4 xl:grid-cols-2">
                    <flux:field>
                        <flux:label for="name">Nombre</flux:label>
                        <flux:input id="name" name="name" value="{{ old('name', $partner->name) }}" required autofocus />
                        <flux:error name="name" />
                    </flux:field>

                    <flux:field>
                        <flux:label for="image">Imagen (PNG)</flux:label>
                        <flux:input id="image" name="image" type="file" />
                        <flux:error name="image" />
                    </flux:field>
                </div>

                <div class="grid gap-4 2xl:grid-cols-12">
                    <flux:field class="2xl:col-span-3">
                        <flux:label for="corporation">Corporación</flux:label>
                        <flux:description>Id del comercio electrónico para el pago.</flux:description>
                        <flux:input id="corporation" name="corporation" value="{{ old('corporation', $partner->corporation) }}" required />
                        <flux:error name="corporation" />
                    </flux:field>

                    <flux:field class="2xl:col-span-3">
                        <flux:label for="merchant_code">Merchant Code</flux:label>
                        <flux:description>Id del comercio electrónico para el pago.</flux:description>
                        <flux:input id="merchant_code" name="merchant_code" value="{{ old('merchant_code', $partner->merchant_code) }}" required />
                        <flux:error name="merchant_code" />
                    </flux:field>

                    <flux:field class="2xl:col-span-6">
                        <flux:label for="merchant_key">Merchant Key</flux:label>
                        <flux:description>Clave del comercio electrónico para el pago.</flux:description>
                        <flux:input id="merchant_key" name="merchant_key" value="{{ old('merchant_key', $partner->merchant_key) }}" required />
                        <flux:error name="merchant_key" />
                    </flux:field>
                </div>

                <div class="flex items-center justify-end gap-3">
                    @if (!$partner->products->count())
                        <flux:modal.trigger name="delete-partner">
                            <flux:button type="button" variant="danger">Eliminar</flux:button>
                        </flux:modal.trigger>
                    @endif

                    <flux:button type="submit" variant="primary">Guardar</flux:button>
                </div>
            </form>
        </flux:card>
    </section>

    @if (!$partner->products->count())
        <flux:modal name="delete-partner">
            <div class="space-y-4">
                <flux:heading size="lg">Eliminar cabecera</flux:heading>
                <flux:text>¿Seguro que quieres eliminar la cabecera "{{ $partner->name }}"?</flux:text>

                <form action="{{ route('partners.destroy', ['partner' => $partner]) }}" method="POST" class="flex justify-end">
                    @csrf
                    @method('delete')
                    <flux:button type="submit" variant="danger">Eliminar</flux:button>
                </form>
            </div>
        </flux:modal>
    @endif
@endsection
