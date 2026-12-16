<div class="flex min-h-0 flex-col gap-4 lg:[height:var(--registration-table-height)]" data-registration-table
    x-data="{
        height: 'calc(100dvh - 2rem)',
        observer: null,
        fit() {
            if (!this.$el.getClientRects().length) return;
            const main = this.$el.closest('[data-flux-main]');
            const bottom = main ? parseFloat(getComputedStyle(main).paddingBottom) : 0;
            const top = this.$el.getBoundingClientRect().top + window.scrollY;
            this.height = Math.max(0, window.innerHeight - top - bottom) + 'px';
        },
        init() {
            this.$nextTick(() => {
                this.fit();
                this.observer = new ResizeObserver(() => this.fit());
                this.observer.observe(this.$el.closest('[data-flux-main]') ?? this.$el.parentElement);
            });
        },
        destroy() {
            this.observer?.disconnect();
        }
    }"
    x-bind:style="{ '--registration-table-height': height }"
    x-on:resize.window.debounce.100ms="fit()">
    <div class="shrink-0 space-y-4 bg-white dark:bg-zinc-800">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
            <div class="flex flex-wrap items-end gap-3">
                <flux:field class="w-full sm:w-64">
                    <flux:label>Buscar</flux:label>
                    <flux:input wire:model.live.debounce.500ms="search" icon="magnifying-glass" aria-label="Buscar asistentes" placeholder="Nombre, email, empresa o cargo" />
                </flux:field>

                <flux:field class="w-full sm:w-44">
                    <flux:label>Estado</flux:label>
                    <flux:select wire:model.live="status">
                        <flux:select.option value="">Todos</flux:select.option>
                        <flux:select.option value="new">Sin valorar ({{ $statusCounts->get('new', 0) }})</flux:select.option>
                        <flux:select.option value="accepted">Aceptadas ({{ $statusCounts->get('accepted', 0) }})</flux:select.option>
                        <flux:select.option value="pending">Pendientes ({{ $statusCounts->get('pending', 0) }})</flux:select.option>
                        <flux:select.option value="paid">Completadas ({{ $statusCounts->get('paid', 0) }})</flux:select.option>
                        <flux:select.option value="denied">Denegadas ({{ $statusCounts->get('denied', 0) }})</flux:select.option>
                        <flux:select.option value="cancelled">Canceladas ({{ $statusCounts->get('cancelled', 0) }})</flux:select.option>
                        <flux:select.option value="verified">Verificadas ({{ $statusCounts->get('verified', 0) }})</flux:select.option>
                    </flux:select>
                </flux:field>

                <flux:field class="w-full sm:w-36">
                    <flux:label>Tipo</flux:label>
                    <flux:select wire:model.live="type">
                        <flux:select.option value="">Todos</flux:select.option>
                        @foreach ($types as $typeOption)
                            <flux:select.option value="{{ $typeOption }}">{{ $typeOption }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </flux:field>
            </div>

            <div class="flex flex-wrap items-center gap-2 lg:ml-auto lg:justify-end">
                <div class="grid min-h-10 items-center">
                    <div class="col-start-1 row-start-1 flex flex-wrap items-center gap-2 lg:justify-end"
                        wire:loading.remove wire:target="selectedRegistrations,selectedAllRegistrations,selectAllResults,status,type,search">
                        @if ($mixedSelection)
                            <flux:callout variant="warning" icon="exclamation-circle" role="status" class="w-64 max-w-full"
                                heading="Selecciona un único estado." />
                        @elseif (count($selectedRegistrations) && empty($availableBulkActions))
                            <flux:callout variant="secondary" icon="information-circle" role="status" class="w-64 max-w-full"
                                heading="Sin cambios disponibles." />
                        @endif

                        @if (in_array('accept', $availableBulkActions, true))
                            <flux:button variant="primary" wire:click="acceptRegistrations"
                                wire:confirm="¿Aceptar la selección? La acción se aplica por compra: {{ $selectedPurchases->count() }} compras que agrupan {{ $purchaseEntries }} entradas.">
                                Aceptar {{ count($selectedRegistrations) }}
                            </flux:button>
                        @endif

                        @if (in_array('deny', $availableBulkActions, true))
                            <flux:button variant="danger" wire:click="denyRegistrations"
                                wire:confirm="¿Denegar {{ count($selectedRegistrations) }} inscripciones seleccionadas? Pertenecen a {{ $selectedPurchases->count() }} compras con {{ $purchaseEntries }} entradas. Las compras de pago se deniegan completas.">
                                Denegar {{ count($selectedRegistrations) }}
                            </flux:button>
                        @endif

                        @if (in_array('verify', $availableBulkActions, true))
                            <flux:button variant="subtle" wire:click="verifyRegistrations"
                                wire:confirm="¿Verificar las {{ count($selectedRegistrations) }} inscripciones seleccionadas?">
                                Verificar {{ count($selectedRegistrations) }}
                            </flux:button>
                        @endif

                    </div>
                    <div class="col-start-1 row-start-1 items-center gap-2" wire:loading.flex
                        wire:target="selectedRegistrations,selectedAllRegistrations,selectAllResults,status,type,search" role="status">
                        <flux:icon.loading class="size-4" />
                        <flux:text size="sm">Actualizando selección…</flux:text>
                    </div>
                </div>
                <flux:dropdown>
                    <flux:button icon:trailing="chevron-down">Más acciones</flux:button>
                    <flux:menu>
                        <flux:modal.trigger name="registration-import"><flux:menu.item icon="arrow-up-tray">Importar inscripciones</flux:menu.item></flux:modal.trigger>
                        <flux:menu.item wire:click="exportRegistrations" icon="arrow-down-tray">Exportar resultados</flux:menu.item>
                        @if ($product->price > 0 && $product->registrations_pending_count > 0)
                            <flux:modal.trigger name="claim-pending-registrations"><flux:menu.item icon="envelope">Reclamar pagos pendientes</flux:menu.item></flux:modal.trigger>
                        @endif
                    </flux:menu>
                </flux:dropdown>
            </div>
        </div>

        @if ($selectedAllRegistrations && count($selectedRegistrations) < $registrations->total())
            <flux:button wire:click="selectAllResults" wire:loading.remove wire:target="selectedRegistrations,selectedAllRegistrations,selectAllResults,status,type,search">Seleccionar los {{ $registrations->total() }} resultados</flux:button>
        @endif

        @if ($bulkFeedback)
            <div class="rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900" role="status">
                {{ $bulkFeedback }}
            </div>
        @endif

    </div>

    <flux:table :paginate="$registrations" container:class="min-h-0 [&>ui-table-scroll-area]:min-h-0 [&>ui-table-scroll-area]:overscroll-contain">
        <flux:table.columns sticky class="bg-white shadow-sm dark:bg-zinc-800">
            <flux:table.column class="w-12">
                <flux:checkbox aria-label="Seleccionar esta página" wire:model.live="selectedAllRegistrations" />
            </flux:table.column>
            <flux:table.column>Asistente</flux:table.column>
            <flux:table.column class="hidden md:table-cell">Tipo</flux:table.column>
            <flux:table.column>Estado</flux:table.column>
            <flux:table.column class="hidden md:table-cell">Fecha</flux:table.column>
            @if ($product->price > 0)
                <flux:table.column class="hidden md:table-cell">Precio</flux:table.column>
            @endif
            <flux:table.column class="hidden 2xl:table-cell">Empresa</flux:table.column>
            <flux:table.column class="hidden xl:table-cell">Contacto</flux:table.column>
            <flux:table.column class="hidden 2xl:table-cell">Detalles</flux:table.column>
            <flux:table.column class="text-right">Acciones</flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @foreach ($registrations as $registration)
                @php
                    $statusColor = match ($registration->status) {
                        'accepted' => 'blue',
                        'paid' => 'green',
                        'denied' => 'red',
                        'cancelled' => 'zinc',
                        'pending' => 'amber',
                        'verified' => 'purple',
                        default => 'zinc',
                    };

                    $registrationPrice = !empty($registration->checkout->amount)
                        ? $registration->checkout->amount / max($registration->checkout->registrations_count, 1)
                        : null;
                @endphp

                <flux:table.row wire:key="registration-row-{{ $registration->id }}">
                    <flux:table.cell class="align-top">
                        <flux:checkbox aria-label="Seleccionar a {{ $registration->user->full_name }}" wire:model.live="selectedRegistrations" value="{{ $registration->id }}" />
                    </flux:table.cell>

                    <flux:table.cell class="align-top">
                        <div class="max-w-48 space-y-1 whitespace-normal break-words sm:max-w-none">
                            <flux:heading size="sm">{{ $registration->user->full_name }}</flux:heading>
                            <flux:text size="sm">{{ $registration->user->email }}</flux:text>

                            @if ($registration->user->status === 'canapero')
                                <flux:button size="sm" variant="danger" wire:click="removeCanapero({{ $registration->user->id }})"
                                    wire:confirm="Vas a quitarle el status de canapero al usuario, ¿estás seguro?">
                                    Canapero
                                </flux:button>
                            @endif
                        </div>
                    </flux:table.cell>

                    <flux:table.cell class="hidden align-top md:table-cell">
                        <flux:text size="sm">{{ $registration->type }}</flux:text>
                    </flux:table.cell>

                    <flux:table.cell class="align-top">
                        <flux:badge color="{{ $statusColor }}">{{ __('registration.'.$registration->status) }}</flux:badge>
                    </flux:table.cell>

                    <flux:table.cell class="hidden align-top md:table-cell">
                        <flux:text size="sm">
                            @if ($product->price > 0)
                                {{ $registration->checkout->paid_at ? 'Pago' : 'Alta' }} ·
                            @endif
                            {{ !empty($registration->checkout->paid_at)
                                ? $registration->checkout->paid_at->translatedFormat('d M Y H:i')
                                : $registration->created_at->translatedFormat('d M Y H:i') }}
                        </flux:text>
                    </flux:table.cell>

                    @if ($product->price > 0)
                        <flux:table.cell class="hidden align-top md:table-cell">
                            <flux:text size="sm">
                                {{ $registrationPrice !== null ? number_format((float) $registrationPrice, 2, ',', '.') . ' EUR' : '' }}
                            </flux:text>
                        </flux:table.cell>
                    @endif


                    <flux:table.cell class="hidden align-top 2xl:table-cell">
                        <div class="space-y-1">
                            <flux:text size="sm">{{ $registration->user->company ?: 'Sin empresa' }}</flux:text>
                            <flux:text size="sm">{{ $registration->user->position ?: 'Sin cargo' }}</flux:text>
                        </div>
                    </flux:table.cell>

                    <flux:table.cell class="hidden align-top xl:table-cell">
                        <div class="space-y-1">
                            <flux:text size="sm">{{ $registration->user->phone ?: 'Sin teléfono' }}</flux:text>
                        </div>
                    </flux:table.cell>

                    <flux:table.cell class="hidden align-top 2xl:table-cell">
                        <div class="space-y-2">
                            @if ($registration->promo)
                                <flux:text size="sm">Promo: {{ $registration->promo }}</flux:text>
                            @endif

                            @foreach ($registration->metadata ?? [] as $key => $value)
                                <flux:text size="sm">{{ $key }}: {{ is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</flux:text>
                            @endforeach

                            @if (!empty($registration->metadata['entourage']))
                                <flux:text size="sm">{{ count($registration->metadata['entourage']) }} acompañantes</flux:text>
                            @endif

                            @if ($registration->checkout->invoice && $registration->checkout->invoice->number)
                                <flux:text size="sm">Factura: {{ $registration->checkout->invoice->number }}</flux:text>
                            @endif

                        </div>
                    </flux:table.cell>

                    <flux:table.cell class="text-right align-top">
                        <div class="flex justify-end">
                            <flux:dropdown>
                                <flux:button size="sm" variant="subtle" icon="ellipsis-horizontal" aria-label="Acciones de {{ $registration->user->full_name }}" />
                                <flux:menu>
                                    <flux:modal.trigger name="registration-resend-{{ $registration->id }}">
                                        <flux:menu.item icon="envelope">Reenviar correo</flux:menu.item>
                                    </flux:modal.trigger>
                                    @if ($registration->status === 'paid' && $registration->checkout->invoice?->number)
                                        <flux:modal.trigger name="invoice-resend-{{ $registration->id }}">
                                            <flux:menu.item icon="envelope">Reenviar factura</flux:menu.item>
                                        </flux:modal.trigger>
                                    @endif
                                    <flux:modal.trigger name="registration-actions-{{ $registration->id }}">
                                        <flux:menu.item>Detalles y gestión</flux:menu.item>
                                    </flux:modal.trigger>
                                </flux:menu>
                            </flux:dropdown>
                        </div>
                        <flux:modal name="registration-actions-{{ $registration->id }}" class="w-full max-w-3xl whitespace-normal text-left">
                            <div class="space-y-6">
                                <header class="space-y-3 pr-8">
                                    <flux:text size="sm">Detalles y gestión · Inscripción #{{ $registration->id }}</flux:text>
                                    <flux:heading size="xl" class="break-words">{{ $registration->user->full_name }}</flux:heading>
                                    <div class="flex flex-wrap gap-2">
                                        <flux:badge color="{{ $statusColor }}">{{ __('registration.'.$registration->status) }}</flux:badge>
                                        <flux:badge>{{ ucfirst($registration->type) }}</flux:badge>
                                    </div>
                                </header>

                                <x-public-identifiers :identifiers="['Inscripción' => $registration->public_id, 'Compra' => $registration->checkout->public_id, 'Usuario' => $registration->user->public_id]" />

                                <section class="space-y-4 rounded-xl bg-zinc-50 p-5 dark:bg-zinc-900/50">
                                    <flux:heading level="3">Datos de contacto</flux:heading>
                                    <dl class="grid gap-4 sm:grid-cols-2">
                                        @foreach (['Email' => $registration->user->email, 'Teléfono' => $registration->user->phone, 'Empresa' => $registration->user->company, 'Cargo' => $registration->user->position] as $label => $value)
                                            <div class="min-w-0 space-y-1">
                                                <dt><flux:text size="sm">{{ $label }}</flux:text></dt>
                                                <dd class="break-words"><flux:heading size="sm">{{ $value ?: 'No indicado' }}</flux:heading></dd>
                                            </div>
                                        @endforeach
                                    </dl>
                                </section>

                                <section class="space-y-4">
                                    <flux:heading level="3">Datos de la inscripción</flux:heading>
                                    <dl class="grid gap-4 sm:grid-cols-2">
                                        <div class="space-y-1">
                                            <dt><flux:text size="sm">Fecha de alta</flux:text></dt>
                                            <dd><flux:heading size="sm">{{ $registration->created_at->format('d/m/Y H:i') }}</flux:heading></dd>
                                        </div>
                                        @if ($product->price > 0 && $registration->checkout->paid_at)
                                            <div class="space-y-1">
                                                <dt><flux:text size="sm">Fecha de pago</flux:text></dt>
                                                <dd><flux:heading size="sm">{{ $registration->checkout->paid_at->format('d/m/Y H:i') }}</flux:heading></dd>
                                            </div>
                                        @endif
                                        @if ($registrationPrice !== null)
                                            <div class="space-y-1">
                                                <dt><flux:text size="sm">Precio por entrada</flux:text></dt>
                                                <dd><flux:heading size="sm">{{ number_format($registrationPrice, 2, ',', '.') }} EUR</flux:heading></dd>
                                            </div>
                                        @endif
                                        @if ($registration->promo)
                                            <div class="space-y-1">
                                                <dt><flux:text size="sm">Promoción</flux:text></dt>
                                                <dd><flux:heading size="sm" class="break-words">{{ $registration->promo }}</flux:heading></dd>
                                            </div>
                                        @endif
                                        @if ($registration->checkout->invoice?->number)
                                            <div class="space-y-1">
                                                <dt><flux:text size="sm">Factura</flux:text></dt>
                                                <dd><flux:heading size="sm">{{ $registration->checkout->invoice->number }}</flux:heading></dd>
                                            </div>
                                        @endif
                                        @foreach (($registration->metadata ?? []) as $key => $value)
                                            @if (is_scalar($value) || ($key === 'entourage' && is_array($value)))
                                                <div class="min-w-0 space-y-1">
                                                    <dt><flux:text size="sm">{{ $key === 'entourage' ? 'Acompañantes' : ucfirst($key) }}</flux:text></dt>
                                                    <dd class="break-words"><flux:heading size="sm">{{ is_array($value) ? count($value) : $value }}</flux:heading></dd>
                                                </div>
                                            @endif
                                        @endforeach
                                    </dl>
                                </section>

                                <flux:separator />

                                <section class="space-y-4">
                                    <div>
                                        <flux:heading level="3">Gestión de la inscripción</flux:heading>
                                        <flux:text size="sm" class="mt-1">Acciones disponibles para este asistente y su compra.</flux:text>
                                    </div>
                                    @if ($registration->user->status !== 'canapero')
                                        <form action="{{ route('users.canapero', $registration->user_id) }}" method="POST" onsubmit="return confirm('¿Marcar a este usuario como canapero?')">
                                            @csrf
                                            <flux:button type="submit" size="sm">Marcar como canapero</flux:button>
                                        </form>
                                    @endif
                                </section>

                                @if ($registration->status === 'paid')
                                    <flux:separator />

                                    <flux:accordion>
                                        <flux:accordion.item>
                                            <flux:accordion.heading>Reasignar entrada</flux:accordion.heading>
                                            <flux:accordion.content>
                                                <flux:text size="sm" class="mb-4">Introduce los datos del nuevo asistente que recibirá esta entrada.</flux:text>

                                                <form action="{{ route('registrations.reassign', ['registration' => $registration]) }}" method="POST"
                                                    class="space-y-4" onsubmit="return confirm('Seguro que quieres reasignar la inscripción?');">
                                                    @csrf

                                                    <div class="grid gap-4 md:grid-cols-2">
                                                        <flux:field>
                                                            <flux:label for="name-{{ $registration->id }}">Nombre</flux:label>
                                                            <flux:input id="name-{{ $registration->id }}" name="name" value="{{ old('name') }}"
                                                                required />
                                                            <flux:error name="name" />
                                                        </flux:field>

                                                        <flux:field>
                                                            <flux:label for="last_name-{{ $registration->id }}">Apellidos</flux:label>
                                                            <flux:input id="last_name-{{ $registration->id }}" name="last_name"
                                                                value="{{ old('last_name') }}" required />
                                                            <flux:error name="last_name" />
                                                        </flux:field>
                                                    </div>

                                                    <flux:field>
                                                        <flux:label for="email-{{ $registration->id }}">Email</flux:label>
                                                        <flux:input id="email-{{ $registration->id }}" name="email" type="email"
                                                            value="{{ old('email') }}" required />
                                                        <flux:error name="email" />
                                                    </flux:field>

                                                    <div class="grid gap-4 md:grid-cols-2">
                                                        <flux:field>
                                                            <flux:label for="company-{{ $registration->id }}">Empresa</flux:label>
                                                            <flux:input id="company-{{ $registration->id }}" name="company"
                                                                value="{{ old('company') }}" />
                                                            <flux:error name="company" />
                                                        </flux:field>

                                                        <flux:field>
                                                            <flux:label for="position-{{ $registration->id }}">Cargo</flux:label>
                                                            <flux:input id="position-{{ $registration->id }}" name="position"
                                                                value="{{ old('position') }}" />
                                                            <flux:error name="position" />
                                                        </flux:field>
                                                    </div>

                                                    <flux:button type="submit" variant="primary">Reasignar</flux:button>
                                                </form>
                                            </flux:accordion.content>
                                        </flux:accordion.item>
                                    </flux:accordion>
                                @endif

                                <flux:separator />

                                <div class="flex flex-wrap gap-3">
                                    @if ($registration->checkout->amount > 0 && ($registration->status === 'new' || $registration->status === 'accepted'))
                                        <form action="{{ route('registrations.update-status', ['registration' => $registration]) }}" method="POST"
                                            onsubmit="return confirm('Seguro que quieres invitar al usuario?');">
                                            @csrf
                                            <input type="hidden" name="action" value="invite">
                                            <flux:button type="submit" variant="subtle" class="w-full">Invitar asistente</flux:button>
                                        </form>
                                    @endif

                                    @if ($registration->checkout->amount > 0 && $registration->status === 'pending')
                                        <form action="{{ route('registrations.update-status', ['registration' => $registration]) }}" method="POST"
                                            onsubmit="return confirm('Seguro que quieres confirmar el pago?');">
                                            @csrf
                                            <input type="hidden" name="action" value="pay">
                                            <flux:button type="submit" variant="primary" class="w-full">Confirmar pago</flux:button>
                                        </form>

                                        @if ($registration->checkout->invoice)
                                            <form action="{{ route('registrations.force-bill', ['invoice' => $registration->checkout->invoice]) }}"
                                                method="POST" onsubmit="return confirm('Seguro que quieres facturar esta compra?');">
                                                @csrf
                                                <flux:button type="submit" variant="subtle" class="w-full">Facturar compra</flux:button>
                                            </form>
                                        @endif
                                    @endif

                                    @if ($registration->checkout->amount > 0 && in_array($registration->status, ['paid', 'pending', 'accepted'], true))
                                        <form action="{{ route('registrations.update-status', ['registration' => $registration]) }}" method="POST"
                                            onsubmit="return confirm('Seguro que quieres cancelar la compra?');">
                                            @csrf
                                            <input type="hidden" name="action" value="cancel">
                                            <flux:button type="submit" variant="danger" class="w-full">Cancelar compra</flux:button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        </flux:modal>

                        <flux:modal name="registration-resend-{{ $registration->id }}" class="w-full max-w-md whitespace-normal text-left">
                            <div class="space-y-6">
                                <div class="space-y-2 pr-6">
                                    <flux:heading size="lg">¿Reenviar correo?</flux:heading>
                                    <flux:text>Se reenviará el correo de esta inscripción a <strong class="break-words">{{ $registration->user->email }}</strong>.</flux:text>
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                                    <flux:button variant="primary" href="{{ route('registrations.resend-email', $registration) }}">Confirmar reenvío</flux:button>
                                </div>
                            </div>
                        </flux:modal>

                        @if ($registration->status === 'paid' && $registration->checkout->invoice?->number)
                            <flux:modal name="invoice-resend-{{ $registration->id }}" class="w-full max-w-md whitespace-normal text-left">
                                <div class="space-y-6">
                                    <div class="space-y-2 pr-6">
                                        <flux:heading size="lg">¿Reenviar factura?</flux:heading>
                                        <flux:text>Se reenviará la factura {{ $registration->checkout->invoice->number }} al destinatario de facturación de esta compra.</flux:text>
                                    </div>
                                    <div class="flex flex-wrap gap-2">
                                        <flux:modal.close><flux:button variant="ghost">Cancelar</flux:button></flux:modal.close>
                                        <flux:button variant="primary" href="{{ route('invoices.resend', $registration->checkout->invoice) }}">Confirmar reenvío</flux:button>
                                    </div>
                                </div>
                            </flux:modal>
                        @endif
                    </flux:table.cell>
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>

    @if ($registrations->isEmpty())
        <flux:text>{{ $search || $status || $type ? 'Ninguna inscripción coincide con los filtros.' : 'Todavía no hay inscripciones.' }}</flux:text>
        @if ($search || $status || $type)
            <flux:button variant="ghost" wire:click="clearFilters">Limpiar filtros</flux:button>
        @endif
    @endif

    <flux:modal name="registration-import">
        <div class="space-y-4">
            <flux:heading size="lg">Importar registros</flux:heading>

            <flux:text>
                Archivo csv con los siguientes campos: name, last_name, email y type
                (posibles valores: asistente, invitado, vip o ponente).
                Admite más columnas, que se almacenarán como metadatos.
            </flux:text>

            <div class="rounded-2xl bg-zinc-50 p-4 text-sm dark:bg-zinc-800/70">
                <code>name,last_name,email,type,mesa</code><br>
                <code>Juan,Pérez,email@ue.es,asistente,1</code>
            </div>

            <form id="importForm" method="POST" action="{{ route('registrations.import') }}" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <input type="hidden" name="product_id" value="{{ $product->id }}">

                <flux:field>
                    <flux:label for="importBills">Archivo</flux:label>
                    <flux:input id="importBills" name="import" type="file" />
                    <flux:error name="import" />
                </flux:field>
            </form>

            <div class="flex justify-end">
                <flux:button type="submit" form="importForm" variant="primary">Importar</flux:button>
            </div>
        </div>
    </flux:modal>

    @if ($product->price > 0 && $product->registrations_pending_count > 0)
        <flux:modal name="claim-pending-registrations">
            <div class="space-y-4">
                <flux:heading size="lg">Reclamar pendientes de pago</flux:heading>
                <flux:text>¿Seguro que quieres mandar un email para reclamar el pago a todos los pendientes?</flux:text>
                <flux:text>Recuerda completar las invitaciones antes de usar esta función.</flux:text>

                <div class="flex justify-end">
                    <flux:button variant="primary" href="{{ route('emails.claim', ['product' => $product]) }}" icon="envelope">
                        Enviar reclamación de pago
                    </flux:button>
                </div>
            </div>
        </flux:modal>
    @endif
</div>
