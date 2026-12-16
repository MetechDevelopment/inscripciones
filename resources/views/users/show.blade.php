@extends('layouts.app')

@section('content')
    <section class="space-y-6">
        <flux:link :href="route('users.index', request()->only('search', 'page', 'role'))">Volver a usuarios</flux:link>
        <div class="flex flex-col gap-4 xl:flex-row xl:items-start xl:justify-between">
            <div class="space-y-2">
                <flux:badge color="blue">Usuario</flux:badge>
                <flux:heading size="xl" level="1">{{ $user->full_name }}</flux:heading>
            </div>

            @can('update', $user)
                <flux:button variant="primary" :href="route('users.edit', ['user' => $user, 'list_role' => request('role')] + request()->only('search', 'page'))" icon="pencil-square">
                    Editar
                </flux:button>
            @endcan
        </div>

        <flux:card>
            <div class="grid gap-4 xl:grid-cols-2">
                <div class="rounded-2xl bg-zinc-50 p-4 dark:bg-zinc-800/70">
                    <flux:text size="sm">Email</flux:text>
                    <flux:heading size="base">{{ $user->email }}</flux:heading>
                </div>
                <div class="rounded-2xl bg-zinc-50 p-4 dark:bg-zinc-800/70">
                    <flux:text size="sm">Teléfono</flux:text>
                    <flux:heading size="base">{{ $user->phone ?: '-' }}</flux:heading>
                </div>
                <div class="rounded-2xl bg-zinc-50 p-4 dark:bg-zinc-800/70">
                    <flux:text size="sm">Empresa</flux:text>
                    <flux:heading size="base">{{ $user->company ?: '-' }}</flux:heading>
                </div>
                <div class="rounded-2xl bg-zinc-50 p-4 dark:bg-zinc-800/70">
                    <flux:text size="sm">Cargo</flux:text>
                    <flux:heading size="base">{{ $user->position ?: '-' }}</flux:heading>
                </div>
            </div>
        </flux:card>

        <x-public-identifiers :identifiers="['Usuario' => $user->public_id]" />

        @can('manageTokens', $user)
            <flux:card class="space-y-6">
                <div class="space-y-2">
                    <flux:heading size="lg">Tokens API</flux:heading>
                    <flux:text>Crea y gestiona tokens personales del usuario.</flux:text>
                </div>

                @if (session('token'))
                    <flux:callout color="green" icon="key">
                        Por favor, copia tu nuevo token, por razones de seguridad, no podrás verlo de nuevo.<br>
                        <strong>{{ session('token') }}</strong>
                    </flux:callout>
                @endif

                <form method="POST" action="{{ route('tokens.store', $user) }}" class="grid gap-3 xl:grid-cols-[1fr_auto] xl:items-end">
                    @csrf
                    <flux:field>
                        <flux:label for="tokenName">Nombre</flux:label>
                        <flux:input id="tokenName" name="name" />
                    </flux:field>

                    <flux:button type="submit" variant="primary">Crear token</flux:button>
                </form>

                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>Nombre</flux:table.column>
                        <flux:table.column>Último uso</flux:table.column>
                        <flux:table.column class="text-right">Acciones</flux:table.column>
                    </flux:table.columns>

                    <flux:table.rows>
                        @foreach ($user->tokens as $token)
                            <flux:table.row>
                                <flux:table.cell>{{ $token->name }}</flux:table.cell>
                                <flux:table.cell>{{ $token->last_used_at ?? '-' }}</flux:table.cell>
                                <flux:table.cell class="text-right">
                                    <form action="{{ route('tokens.destroy', ['user' => $user, 'id' => $token->id]) }}" method="POST"
                                        onsubmit="return confirm('¿Seguro que quieres borrar el token?')">
                                        @csrf
                                        @method('DELETE')
                                        <flux:button type="submit" variant="danger" size="sm">Eliminar</flux:button>
                                    </form>
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            </flux:card>
        @endcan
    </section>
@endsection
