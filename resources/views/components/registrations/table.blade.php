@props(['showCreateAction' => true])

@php
    $claimableProduct = $product ?? $registrations->first()?->product;
@endphp

<div class="space-y-5">
    <div class="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
        <div class="space-y-1">
            <flux:heading size="lg">Listado de inscripciones</flux:heading>
            <flux:text>{{ $registrations->total() }} registros visibles en esta consulta.</flux:text>
        </div>

        <div class="flex flex-wrap gap-2">
            @if ($showCreateAction)
                <flux:button href="{{ route('registrations.create') }}" icon="plus">Nueva inscripción</flux:button>
            @endif

            @if ($claimableProduct && !$showProduct && $claimableProduct->registrations->count() > 0)
                <flux:modal.trigger name="claim-registrations">
                    <flux:button variant="danger" icon="envelope">Reclamar no pagados</flux:button>
                </flux:modal.trigger>
            @endif
        </div>
    </div>

    @if ($registrations->isEmpty())
        <div class="rounded-2xl border border-dashed border-zinc-300 p-8 text-center dark:border-zinc-700">
            <flux:heading size="base">No hay inscripciones para mostrar</flux:heading>
            <flux:text class="mt-2">Cuando entren registros en esta vista aparecerán aquí automáticamente.</flux:text>
        </div>
    @else
        <flux:table :paginate="$registrations">
            <flux:table.columns>
                @if ($showProduct)
                    <flux:table.column>Producto</flux:table.column>
                @else
                    <flux:table.column>Estado</flux:table.column>
                @endif
                <flux:table.column>Fecha</flux:table.column>
                <flux:table.column>Asistente</flux:table.column>
                <flux:table.column class="hidden 2xl:table-cell">Empresa</flux:table.column>
                <flux:table.column class="hidden xl:table-cell">Contacto</flux:table.column>
                <flux:table.column class="hidden 2xl:table-cell">Detalles</flux:table.column>
                @if (!$showProduct)
                    <flux:table.column class="text-right">Acciones</flux:table.column>
                @endif
            </flux:table.columns>

            <flux:table.rows>
                @foreach ($registrations as $index => $registration)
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
                    @endphp

                    <flux:table.row>
                        @if ($showProduct)
                            <flux:table.cell class="align-top">
                                <div class="space-y-1">
                                    <flux:heading size="sm">{{ $registration->product->name }}</flux:heading>
                                    <flux:badge color="blue" size="sm">{{ ucfirst($registration->product->mode) }}</flux:badge>
                                </div>
                            </flux:table.cell>
                        @else
                            <flux:table.cell class="align-top">
                                <flux:badge color="{{ $statusColor }}">{{ __('registration.'.$registration->status) }}</flux:badge>
                            </flux:table.cell>
                        @endif

                        <flux:table.cell class="align-top">
                            <div class="space-y-1">
                                <flux:text size="sm">
                                    {{ !empty($registration->checkout->paid_at)
                                        ? $registration->checkout->paid_at->translatedFormat('d M Y H:i')
                                        : $registration->created_at->translatedFormat('d M Y H:i') }}
                                </flux:text>
                                @if (!empty($registration->checkout->amount))
                                    <flux:text size="sm">
                                        {{ number_format((float) $registration->checkout->amount, 2, ',', '.') }} EUR
                                    </flux:text>
                                @endif
                            </div>
                        </flux:table.cell>

                        <flux:table.cell class="align-top">
                            <div class="space-y-1">
                                <flux:heading size="sm">{{ $registration->user->full_name }}</flux:heading>
                                @if ($registration->type)
                                    <flux:text size="sm">{{ ucfirst($registration->type) }}</flux:text>
                                @endif
                            </div>
                        </flux:table.cell>

                        <flux:table.cell class="hidden align-top 2xl:table-cell">
                            <div class="space-y-1">
                                <flux:text size="sm">{{ $registration->user->company ?: 'Sin empresa' }}</flux:text>
                                <flux:text size="sm">{{ $registration->user->position ?: 'Sin cargo' }}</flux:text>
                            </div>
                        </flux:table.cell>

                        <flux:table.cell class="hidden align-top xl:table-cell">
                            <div class="space-y-1">
                                <flux:text size="sm">{{ $registration->user->email }}</flux:text>
                                <flux:text size="sm">{{ $registration->user->phone ?: 'Sin teléfono' }}</flux:text>
                            </div>
                        </flux:table.cell>

                        <flux:table.cell class="hidden align-top 2xl:table-cell">
                            <div class="space-y-1">
                                @if ($registration->promo)
                                    <flux:text size="sm">Promo: {{ $registration->promo }}</flux:text>
                                @endif

                                @if (!empty($registration->metadata['entourage']))
                                    <flux:text size="sm">{{ count($registration->metadata['entourage']) }} acompañantes</flux:text>
                                @endif

                                @if ($registration->checkout->invoice && $registration->checkout->invoice->number)
                                    <flux:text size="sm">Factura: {{ $registration->checkout->invoice->number }}</flux:text>
                                @endif
                            </div>
                        </flux:table.cell>

                        @if (!$showProduct)
                            <flux:table.cell class="text-right align-top">
                                <div class="flex justify-end">
                                    <flux:modal.trigger name="registration-actions-{{ $index }}">
                                        <flux:button variant="subtle" size="sm" icon="cog-6-tooth">Gestionar</flux:button>
                                    </flux:modal.trigger>
                                </div>

                                <flux:modal name="registration-actions-{{ $index }}">
                                    <div class="space-y-6">
                                        <div class="space-y-2">
                                            <flux:heading size="lg">Acciones sobre la inscripción</flux:heading>
                                            <flux:text>{{ $registration->user->full_name }} · {{ $registration->product->name }}</flux:text>
                                        </div>

                                        <div class="grid gap-3 md:grid-cols-2">
                                            <flux:button variant="primary"
                                                href="{{ route('registrations.resend-email', ['registration' => $registration]) }}"
                                                icon="paper-airplane">
                                                Reenviar email
                                            </flux:button>

                                            @if ($registration->status === 'paid' && $registration->checkout->invoice && $registration->checkout->invoice->number)
                                                <flux:button variant="subtle"
                                                    href="{{ route('invoices.resend', ['invoice' => $registration->checkout->invoice]) }}"
                                                    icon="document-text">
                                                    Reenviar factura
                                                </flux:button>
                                            @endif
                                        </div>

                                        <flux:separator />

                                        <div class="space-y-3">
                                            <flux:heading size="base">Reasignar entrada</flux:heading>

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
                                        </div>

                                        <flux:separator />

                                        <div class="grid gap-3 md:grid-cols-2">
                                            @if ($registration->status !== 'paid' && $registration->status !== 'accepted' && $registration->status !== 'pending')
                                                <form action="{{ route('registrations.update-status', ['registration' => $registration]) }}"
                                                    method="POST" onsubmit="return confirm('Seguro que quieres aceptar la inscripción?');">
                                                    @csrf
                                                    <input type="hidden" name="action"
                                                        value="{{ $claimableProduct && $claimableProduct->price > 0 ? 'accept' : 'pay' }}">
                                                    <flux:button type="submit" variant="primary" class="w-full">Confirmar solicitud</flux:button>
                                                </form>
                                            @endif

                                            @if ($registration->status === 'new' || $registration->status === 'accepted')
                                                <form action="{{ route('registrations.update-status', ['registration' => $registration]) }}"
                                                    method="POST" onsubmit="return confirm('Seguro que quieres invitar al usuario?');">
                                                    @csrf
                                                    <input type="hidden" name="action" value="invite">
                                                    <flux:button type="submit" variant="subtle" class="w-full">Invitar asistente</flux:button>
                                                </form>
                                            @endif

                                            @if ($registration->status === 'new')
                                                <form action="{{ route('registrations.update-status', ['registration' => $registration]) }}"
                                                    method="POST" onsubmit="return confirm('Seguro que quieres denegar la inscripción?');">
                                                    @csrf
                                                    <input type="hidden" name="action" value="deny">
                                                    <flux:button type="submit" variant="danger" class="w-full">Denegar solicitud</flux:button>
                                                </form>
                                            @endif

                                            @if ($registration->status === 'pending')
                                                <form action="{{ route('registrations.update-status', ['registration' => $registration]) }}"
                                                    method="POST" onsubmit="return confirm('Seguro que quieres confirmar el pago?');">
                                                    @csrf
                                                    <input type="hidden" name="action" value="pay">
                                                    <flux:button type="submit" variant="primary" class="w-full">Confirmar pago</flux:button>
                                                </form>
                                            @endif

                                            @if ($registration->status === 'pending' && $registration->checkout->invoice)
                                                <form
                                                    action="{{ route('registrations.force-bill', ['invoice' => $registration->checkout->invoice]) }}"
                                                    method="POST" onsubmit="return confirm('Seguro que quieres facturar esta compra?');">
                                                    @csrf
                                                    <flux:button type="submit" variant="subtle" class="w-full">Facturar compra</flux:button>
                                                </form>
                                            @endif

                                            @if (in_array($registration->status, ['paid', 'pending', 'accepted'], true))
                                                <form action="{{ route('registrations.update-status', ['registration' => $registration]) }}"
                                                    method="POST" onsubmit="return confirm('Seguro que quieres cancelar la compra?');">
                                                    @csrf
                                                    <input type="hidden" name="action" value="cancel">
                                                    <flux:button type="submit" variant="danger" class="w-full">Cancelar compra</flux:button>
                                                </form>
                                            @endif
                                        </div>
                                    </div>
                                </flux:modal>
                            </flux:table.cell>
                        @endif
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif

    @if ($claimableProduct && !$showProduct && $claimableProduct->registrations->count() > 0)
        <flux:modal name="claim-registrations">
            <div class="space-y-4">
                <flux:heading size="lg">Reclamar pendientes de pago</flux:heading>
                <flux:text>Se enviará un recordatorio a todos los registros pendientes de este producto.</flux:text>
                <flux:text>Recuerda completar las invitaciones antes de usar esta función.</flux:text>

                <div class="flex justify-end">
                    <flux:button variant="primary" href="{{ route('emails.claim', ['product' => $claimableProduct]) }}" icon="envelope">
                        Enviar reclamación de pago
                    </flux:button>
                </div>
            </div>
        </flux:modal>
    @endif
</div>
