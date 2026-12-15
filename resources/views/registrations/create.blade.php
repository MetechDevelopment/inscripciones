@extends('layouts.app')

@section('content')
    <section class="space-y-6">
        <div class="space-y-2">
            <flux:badge color="blue">Inscripciones</flux:badge>
            <flux:heading size="xl" level="1">Nueva Inscripción</flux:heading>
            <flux:text>Asigna un asistente a un producto activo.</flux:text>
        </div>

        <flux:card>
            <form action="{{ route('registrations.store') }}" method="POST" class="space-y-6">
                @csrf

                <div class="grid gap-4 xl:grid-cols-2">
                    <flux:field>
                        <flux:label for="product_id">Producto</flux:label>
                        <flux:select id="product_id" name="product_id" required>
                            <flux:select.option value="" disabled :selected="old('product_id') === null">Selecciona un producto</flux:select.option>
                            @foreach ($products as $product)
                                <flux:select.option value="{{ $product->id }}" :selected="(string) old('product_id') === (string) $product->id">
                                    {{ $product->name }}
                                </flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:error name="product_id" />
                    </flux:field>

                    <flux:field>
                        <flux:label for="user_id">Usuario</flux:label>
                        <flux:select id="user_id" name="user_id" required>
                            <flux:select.option value="" disabled :selected="old('user_id') === null">Selecciona un usuario</flux:select.option>
                            @foreach ($users as $user)
                                <flux:select.option value="{{ $user->id }}" :selected="(string) old('user_id') === (string) $user->id">
                                    {{ $user->full_name }} {{ '<' . $user->email . '>' }}
                                </flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:description>
                            Si no existe el usuario, <a class="underline" href="{{ route('users.create') }}">créalo aquí</a>.
                        </flux:description>
                        <flux:error name="user_id" />
                    </flux:field>
                </div>

                <div class="flex justify-end">
                    <flux:button type="submit" variant="primary">Guardar</flux:button>
                </div>
            </form>
        </flux:card>
    </section>
@endsection
