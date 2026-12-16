@extends('layouts.app')

@section('content')
    @php
        $listContext = request()->only('from', 'search', 'campaign', 'list_mode', 'list_page', 'catalog_partner', 'catalog_campaign', 'catalog_page');
        $fromDashboard = request('from') === 'inicio';
        $listUrl = $fromDashboard
            ? route('dashboard', request()->only('search', 'campaign') + ['mode' => request('list_mode'), 'page' => request('list_page', 1)])
            : route('products.index', request()->only('search') + [
                'partner' => request('catalog_partner') === 'all' ? '' : request('catalog_partner'),
                'campaign' => request('catalog_campaign'),
                'page' => request('catalog_page', 1),
            ]);
    @endphp
    <section class="space-y-5">
        <flux:breadcrumbs>
            <flux:breadcrumbs.item :href="$listUrl">{{ $fromDashboard ? 'Inicio' : 'Productos' }}</flux:breadcrumbs.item>
            <flux:breadcrumbs.item>{{ $product->name }}</flux:breadcrumbs.item>
        </flux:breadcrumbs>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <flux:heading size="xl" level="1">{{ $product->name }}</flux:heading>
                <flux:badge :color="$product->status === 'active' ? 'green' : 'zinc'">{{ $product->status === 'active' ? 'Inscripciones API activas' : 'Inscripciones API desactivadas' }}</flux:badge>
                <flux:text>{{ $product->campaign->name }} · {{ $product->start_date->format('d/m/Y H:i') }} – {{ $product->end_date->format('d/m/Y H:i') }}</flux:text>
            </div>
            @if (Auth::user()->role === 'superadmin')
                <flux:button :href="route('products.create', ['duplicate' => $product->id])">Duplicar producto</flux:button>
                <flux:button :href="route('products.edit', ['product' => $product] + $listContext)" icon="pencil-square">Editar producto</flux:button>
            @endif
        </div>
        @foreach (['success' => 'green', 'danger' => 'red'] as $key => $color)
            @if (session()->has($key))
                <flux:callout :color="$color">{!! session($key) !!}</flux:callout>
            @endif
        @endforeach
        @if (session('campaign_token_notice') === $product->id)
            @include('products._campaign-token-notice')
        @endif
        <flux:tab.group>
            <flux:tabs>
                <flux:tab name="registrations">Inscripciones</flux:tab>
                <flux:tab name="details">Detalles</flux:tab>
            </flux:tabs>
            <flux:tab.panel name="registrations">
                <livewire:registration.table :product="$product" />
            </flux:tab.panel>
            <flux:tab.panel name="details" class="space-y-6">
                <div class="grid items-start gap-6 lg:grid-cols-3">
                    <flux:card body="inset" variant="soft" class="min-w-0 lg:col-span-2" aria-labelledby="product-details-heading">
                        <flux:card.header>
                            <flux:card.heading size="lg" level="2" id="product-details-heading">Ficha del producto</flux:card.heading>
                            <flux:card.subheading>Información general del evento y su campaña.</flux:card.subheading>
                        </flux:card.header>
                        <flux:card.body class="space-y-6">
                            <div class="flex flex-wrap gap-2">
                                <flux:badge :icon="$product->mode === 'presencial' ? 'map-pin' : 'computer-desktop'">{{ ucfirst($product->mode) }}</flux:badge>
                                <flux:badge color="blue" icon="ticket">{{ $product->price > 0 ? number_format($product->price, 2, ',', '.').' EUR' : 'Acceso gratuito' }}</flux:badge>
                            </div>

                            @if ($product->campaign->image)
                                <figure class="rounded-xl bg-zinc-50 p-4 dark:bg-zinc-900/50">
                                    <img src="{{ asset('storage/'.$product->campaign->image) }}" alt="{{ $product->campaign->name }}"
                                        class="mx-auto max-h-48 w-full object-contain">
                                </figure>
                            @endif

                            <dl class="grid gap-5 sm:grid-cols-2">
                                <div class="min-w-0 space-y-1">
                                    <dt><flux:text size="sm">Cabecera</flux:text></dt>
                                    <dd><flux:heading class="break-words">{{ $product->campaign->partner->name }}</flux:heading></dd>
                                </div>
                                <div class="min-w-0 space-y-1">
                                    <dt><flux:text size="sm">Campaña</flux:text></dt>
                                    <dd><flux:heading class="break-words">{{ $product->campaign->name }}</flux:heading></dd>
                                </div>
                            </dl>

                            <x-public-identifiers :identifiers="['Producto' => $product->public_id, 'Campaña' => $product->campaign->public_id]" />

                            @if ($product->description)
                                <flux:separator />
                                <div class="space-y-2">
                                    <flux:heading level="3">Descripción</flux:heading>
                                    <flux:text class="whitespace-pre-line break-words leading-relaxed">{{ $product->description }}</flux:text>
                                </div>
                            @endif
                        </flux:card.body>
                    </flux:card>

                    <flux:card variant="soft" body="inset" class="min-w-0" aria-labelledby="product-schedule-heading">
                        <flux:card.header>
                            <flux:card.heading size="lg" level="2" id="product-schedule-heading">Cuándo y dónde</flux:card.heading>
                            <flux:card.subheading>Calendario y lugar de celebración.</flux:card.subheading>
                        </flux:card.header>
                        <flux:card.body>
                            <dl class="space-y-5">
                                <div class="flex items-start gap-3">
                                    <flux:icon.calendar-days class="mt-1 size-5 shrink-0 text-zinc-400" />
                                    <div class="space-y-1">
                                        <dt><flux:text size="sm">Inicio</flux:text></dt>
                                        <dd class="space-y-1">
                                            <flux:heading>{{ $product->start_date->translatedFormat('d M Y') }}</flux:heading>
                                            <flux:text size="sm">{{ $product->start_date->format('H:i') }} h</flux:text>
                                        </dd>
                                    </div>
                                </div>
                                <div class="flex items-start gap-3">
                                    <flux:icon.clock class="mt-1 size-5 shrink-0 text-zinc-400" />
                                    <div class="space-y-1">
                                        <dt><flux:text size="sm">Fin</flux:text></dt>
                                        <dd class="space-y-1">
                                            <flux:heading>{{ $product->end_date->translatedFormat('d M Y') }}</flux:heading>
                                            <flux:text size="sm">{{ $product->end_date->format('H:i') }} h</flux:text>
                                        </dd>
                                    </div>
                                </div>
                            </dl>

                            <flux:separator class="my-5" />

                            <div class="flex items-start gap-3">
                                <flux:icon :name="$product->mode === 'presencial' ? 'map-pin' : 'computer-desktop'" class="mt-1 size-5 shrink-0 text-zinc-400" />
                                <div class="min-w-0 space-y-1">
                                    <flux:text size="sm">{{ $product->mode === 'presencial' ? 'Ubicación' : 'Modalidad' }}</flux:text>
                                    <flux:heading class="whitespace-pre-line break-words">{{ $product->mode === 'presencial' ? ($product->place ?: 'Lugar pendiente de definir') : 'Evento online' }}</flux:heading>
                                </div>
                            </div>
                        </flux:card.body>
                    </flux:card>
                </div>

                <section class="space-y-4" aria-labelledby="product-registration-summary">
                    <div class="space-y-1">
                        <flux:heading size="lg" level="2" id="product-registration-summary">Resumen de inscripciones</flux:heading>
                        <flux:text size="sm">Una vista rápida del estado de las inscripciones.</flux:text>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-3">
                        <flux:card size="sm" class="min-w-0">
                            <div class="flex items-center justify-between gap-3">
                                <flux:text size="sm">Completadas</flux:text>
                                <flux:icon.check-circle class="size-5 text-green-600 dark:text-green-400" />
                            </div>
                            <flux:heading size="2xl" class="mt-3 tabular-nums">{{ $product->registrations_paid_count }}</flux:heading>
                            <flux:text size="sm" class="mt-2">Inscripciones en estado completado.</flux:text>
                        </flux:card>
                        <flux:card size="sm" class="min-w-0">
                            <div class="flex items-center justify-between gap-3">
                                <flux:text size="sm">Pendientes</flux:text>
                                <flux:icon.clock class="size-5 text-amber-600 dark:text-amber-400" />
                            </div>
                            <flux:heading size="2xl" class="mt-3 tabular-nums">{{ $product->registrations_pending_count }}</flux:heading>
                            <flux:text size="sm" class="mt-2">Aceptadas o pendientes de pago.</flux:text>
                        </flux:card>
                        <flux:card size="sm" class="min-w-0">
                            <div class="flex items-center justify-between gap-3">
                                <flux:text size="sm">Asistentes previstos</flux:text>
                                <flux:icon.users class="size-5 text-blue-600 dark:text-blue-400" />
                            </div>
                            <flux:heading size="2xl" class="mt-3 tabular-nums">{{ $product->registrations_entourage_count }}</flux:heading>
                            <flux:text size="sm" class="mt-2">Inscripciones completadas y sus acompañantes.</flux:text>
                        </flux:card>
                    </div>
                </section>
            </flux:tab.panel>
        </flux:tab.group>
    </section>
@endsection
