@extends('layouts.app')

@section('content')
    <section class="space-y-6">
        <div class="space-y-2">
            <flux:badge color="blue">Inscripciones</flux:badge>
            <flux:heading size="xl" level="1">Editar Inscripción</flux:heading>
            <flux:text>Reasigna producto o usuario para esta inscripción.</flux:text>
        </div>

        <flux:card>
            <form action="{{ route('registrations.update', ['registration' => $registration]) }}" method="POST" class="space-y-6">
                @csrf
                @method('PUT')

                <x-public-identifiers :identifiers="['Inscripción' => $registration->public_id, 'Compra' => $registration->checkout->public_id, 'Usuario' => $registration->user->public_id]" />

                <div class="grid gap-4 xl:grid-cols-2">
                    <flux:field>
                        <flux:label for="product_id">Producto</flux:label>
                        <flux:select id="product_id" name="product_id" required>
                            @foreach ($products as $product)
                                <flux:select.option value="{{ $product->id }}" :selected="(string) old('product_id', $registration->product_id) === (string) $product->id">
                                    {{ $product->name }}
                                </flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:error name="product_id" />
                    </flux:field>

                    <flux:field>
                        <flux:label for="user_id">Usuario</flux:label>
                        <flux:select id="user_id" name="user_id" required>
                            @foreach ($users as $user)
                                <flux:select.option value="{{ $user->id }}" :selected="(string) old('user_id', $registration->user_id) === (string) $user->id">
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

                <div class="flex items-center justify-end gap-3">
                    <flux:modal.trigger name="delete-registration">
                        <flux:button type="button" variant="danger">Eliminar</flux:button>
                    </flux:modal.trigger>

                    <flux:button type="submit" variant="primary">Guardar</flux:button>
                </div>
            </form>
        </flux:card>
    </section>

    <flux:modal name="delete-registration">
        <div class="space-y-4">
            <flux:heading size="lg">Eliminar inscripción</flux:heading>
            <flux:text>
                ¿Seguro que quieres eliminar la inscripción de {{ $registration->user->full_name }} a {{ $registration->product->name }}?
            </flux:text>

            <form action="{{ route('registrations.destroy', ['registration' => $registration]) }}" method="POST" class="flex justify-end">
                @csrf
                @method('delete')
                <flux:button type="submit" variant="danger">Eliminar</flux:button>
            </form>
        </div>
    </flux:modal>
@endsection
