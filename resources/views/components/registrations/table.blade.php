<div class="table-responsive">
    <div class="toolbar">
        <button type="button" class="btn btn-info" data-toggle="modal" data-target="#importModal">
            Importar <i class="lni lni-upload"></i>
        </button>
        <div class="dropdown d-inline">
            <button class="btn btn-secondary dropdown-toggle" type="button" data-toggle="dropdown" aria-expanded="false">
                Estado
            </button>
            <div class="dropdown-menu">
                <button type="button" class="dropdown-item" wire:click="setStatus('')">Todos</button>
                <button type="button" class="dropdown-item" wire:click="setStatus('new')">Nuevos</button>
                <button type="button" class="dropdown-item" wire:click="setStatus('paid')">Pagada</button>
                <button type="button" class="dropdown-item" wire:click="setStatus('denied')">Denegada</button>
            </div>
        </div>
        @if (count($selectedRegistrations))
            <div class="dropdown d-inline">
                <button class="btn btn-primary dropdown-toggle" type="button" data-toggle="dropdown"
                    aria-expanded="false">
                    Acciones
                </button>
                <div class="dropdown-menu">
                    <button type="button" class="dropdown-item" wire:click="confirmRegistrations">Confirmar
                        {{ count($selectedRegistrations) }}
                        solicitudes</button>
                    <button type="button" class="dropdown-item" wire:click="denyRegistrations">Denegar
                        {{ count($selectedRegistrations) }}
                        solicitudes</button>
                </div>
            </div>
        @endif
        @if (!$showProduct && $product->registrations->count() > 0)
            <a href="#0" class="btn btn-danger" data-toggle="modal" data-target="#claim">Reclamar no pagados</a>
            <x-modal :id="'claim'" :title="'Reclamar pendientes de pago'" :footer="''">
                <p>¿Seguro que quieres mandar un email para reclamar el pago a TODOS los pendientes?</p>
                <p class="text-danger"><strong>Recuerda completar las invitaciones antes de usar esta función.</strong>
                </p>
                <p><a href="{{ route('emails.claim', ['product' => $registrations[0]->product]) }}"
                        class="btn btn-success">Enviar reclamacion de pago</a></p>
            </x-modal>
        @endif
    </div>
    <div class="my-4">
        {{ $registrations->links() }}
    </div>
    <table class="table">
        <thead>
            <tr>
                <th>
                    <input type="checkbox" class="form-check-input" wire:model="selectedAllRegistrations">
                </th>
                @if ($showProduct)
                    <th>Producto</th>
                @else
                    <th>Status</th>
                @endif
                <th>Fecha Insc./Pago</th>
                <th>Precio</th>
                <th>Nombre</th>
                <th>Empresa</th>
                <th>Contacto</th>
                <th>Otros</th>
                @if (!$showProduct)
                    <th></th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($registrations as $index => $registration)
                <tr>
                    <td>
                        <input type="checkbox" class="form-check-input" wire:model="selectedRegistration"
                            value="{{ $registration->id }}">
                    </td>
                    @if ($showProduct)
                        <td>
                            {{ $registration->product->name }} <span
                                class="badge badge-info">{{ $registration->product->mode }}</span>
                        </td>
                    @else
                        <td
                            class="alert {{ $registration->status === 'accepted' ? 'alert-info' : ($registration->status === 'paid' ? 'alert-success' : ($registration->status === 'denied' ? 'alert-danger' : ($registration->status === 'cancelled' ? 'alert-warning' : ($registration->status === 'pending' ? 'alert-info' : '')))) }}">
                            {{-- <i class="ion {{ $registration->status === 'accepted' ? 'ion-thumbsup' : ($registration->status === 'paid' ? 'ion-cash' : ($registration->status === 'denied' ? 'ion-thumbsdown' : ($registration->status === 'cancelled' ? 'ion-close-circled' : ''))) }}" aria-hidden="true"></i> --}}
                            {{ __($registration->status) }}
                        </td>
                    @endif
                    <td>{{ !empty($registration->checkout->paid_at)
                        ? $registration->checkout->paid_at->format('d-m-Y
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                          H:i')
                        : $registration->created_at->format('d-m-Y
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                          H:i') }}
                    </td>
                    <td>{{ !empty($registration->checkout->amount) ? $registration->checkout->amount . '€' : '' }}</td>
                    <td>{{ $registration->user->full_name }}</td>
                    <td>{{ $registration->user->company }}<br><small>{{ $registration->user->position }}</small></td>
                    <td>{{ $registration->user->email }}<br>{{ $registration->user->phone }}</td>
                    <td>
                        {{ $registration->promo }}
                        {{ !empty($registration->metadata['entourage']) ? count($registration->metadata['entourage']) . ' acompañates' : '' }}
                        @if ($registration->checkout->invoice && $registration->checkout->invoice->number)
                            factura: {{ $registration->checkout->invoice->number }}
                        @endif
                    </td>
                    @if (!$showProduct)
                        <td>
                            <a href="#0" data-toggle="modal" data-target="#actionsModal{{ $index }}"><i
                                    class="ion ion-gear-a" aria-hidden="true"></i>&ensp;acciones</a>
                            <x-modal :id="'actionsModal' . $index" :title="'Acciones sobre la inscripción'" :footer="''" :size="'modal-lg'">
                                <div class="row mb-3">
                                    <div class="col-sm">
                                        <a href="{{ route('registrations.resend-email', ['registration' => $registration]) }}"
                                            class="btn btn-success btn-block"
                                            onsubmit="return confirm('Seguro que quieres reenviar el email?');">
                                            Reenviar email
                                        </a>
                                    </div>
                                    @if ($registration->status === 'paid')
                                        @if ($registration->checkout->invoice && $registration->checkout->invoice->number)
                                            <div class="col-sm">
                                                <a href="{{ route('invoices.resend', ['invoice' => $registration->checkout->invoice]) }}"
                                                    class="btn btn-info btn-block"
                                                    onsubmit="return confirm('Seguro que quieres reenviar la factura?');">
                                                    Reenviar factura
                                                </a>
                                            </div>
                                        @endif
                                        <div class="col-sm">
                                            <button type="button" data-toggle="collapse"
                                                data-target="#reassignRegistration" aria-expanded="false"
                                                aria-controls="reassignRegistration"
                                                class="btn btn-primary btn-block">Reasignar entrada
                                            </button>
                                        </div>
                                    @endif
                                </div>
                                <div class="row">
                                    <div class="col">
                                        <div class="collapse" id="reassignRegistration">
                                            <div class="card border-primary mb-3" style="border: 1px solid">
                                                <div class="card-body">
                                                    <form
                                                        action="{{ route('registrations.reassign', ['registration' => $registration]) }}"
                                                        method="POST"
                                                        onsubmit="return confirm('Seguro que quieres reasignar la inscripción?');">
                                                        @csrf
                                                        <div class="form-row mb-4">
                                                            <div class="col-sm">
                                                                <label for="name">Nombre *</label>
                                                                <input type="text" id="name" name="name"
                                                                    autofocus required
                                                                    class="form-control {{ $errors->has('name') ? 'is-invalid' : '' }}"
                                                                    value="{{ old('name') }}">
                                                                @if ($errors->has('name'))
                                                                    <div class="invalid-feedback">
                                                                        {{ $errors->first('name') }}</div>
                                                                @endif
                                                            </div>
                                                            <div class="col-sm">
                                                                <label for="last_name">Apellidos *</label>
                                                                <input type="text" id="last_name" name="last_name"
                                                                    required
                                                                    class="form-control {{ $errors->has('last_name') ? 'is-invalid' : '' }}"
                                                                    value="{{ old('last_name') }}">
                                                                @if ($errors->has('last_name'))
                                                                    <div class="invalid-feedback">
                                                                        {{ $errors->first('last_name') }}</div>
                                                                @endif
                                                            </div>
                                                        </div>
                                                        <div class="form-row mb-4">
                                                            <div class="col">
                                                                <label for="email">Email *</label>
                                                                <input type="email" id="email" name="email"
                                                                    required
                                                                    class="form-control {{ $errors->has('email') ? 'is-invalid' : '' }}"
                                                                    value="{{ old('email') }}">
                                                                @if ($errors->has('email'))
                                                                    <div class="invalid-feedback">
                                                                        {{ $errors->first('email') }}</div>
                                                                @endif
                                                            </div>
                                                        </div>
                                                        <div class="form-row mb-4">
                                                            <div class="col-sm">
                                                                <label for="company">Empresa</label>
                                                                <input type="text" id="company" name="company"
                                                                    class="form-control {{ $errors->has('company') ? 'is-invalid' : '' }}"
                                                                    value="{{ old('company') }}">
                                                                @if ($errors->has('company'))
                                                                    <div class="invalid-feedback">
                                                                        {{ $errors->first('company') }}</div>
                                                                @endif
                                                            </div>
                                                            <div class="col-sm">
                                                                <label for="position">Cargo</label>
                                                                <input type="text" id="position" name="position"
                                                                    class="form-control {{ $errors->has('position') ? 'is-invalid' : '' }}"
                                                                    value="{{ old('position') }}">
                                                                @if ($errors->has('position'))
                                                                    <div class="invalid-feedback">
                                                                        {{ $errors->first('position') }}</div>
                                                                @endif
                                                            </div>
                                                        </div>
                                                        <button type="submit"
                                                            class="btn btn-secondary">Reasignar</button>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <hr>
                                <div class="row">
                                    @if ($registration->status !== 'paid' && $registration->status !== 'accepted' && $registration->status !== 'pending')
                                        <div class="col-sm">
                                            <form
                                                action="{{ route('registrations.update-status', ['registration' => $registration]) }}"
                                                method="POST"
                                                onsubmit="return confirm('Seguro que quieres aceptar la inscripción?');">
                                                @if ($product->price > 0)
                                                    <input type="hidden" name="action" value="accept">
                                                @else
                                                    <input type="hidden" name="action" value="pay">
                                                @endif
                                                @csrf
                                                <button type="submit" class="btn btn-success btn-block">Confirmar
                                                    solicitud</button>
                                            </form>
                                        </div>
                                    @endif
                                    @if ($registration->status === 'new' || $registration->status === 'accepted')
                                        <div class="col-sm">
                                            <form
                                                action="{{ route('registrations.update-status', ['registration' => $registration]) }}"
                                                method="POST"
                                                onsubmit="return confirm('Seguro que quieres invitar al usuario?');">
                                                <input type="hidden" name="action" value="invite">
                                                @csrf
                                                <button type="submit" class="btn btn-info btn-block">Invitar
                                                    Asistente</button>
                                            </form>
                                        </div>
                                    @endif
                                    @if ($registration->status === 'new')
                                        <div class="col-sm">
                                            <form
                                                action="{{ route('registrations.update-status', ['registration' => $registration]) }}"
                                                method="POST"
                                                onsubmit="return confirm('Seguro que quieres denegar la inscripción?');">
                                                <input type="hidden" name="action" value="deny">
                                                @csrf
                                                <button type="submit" class="btn btn-danger btn-block">Denegar
                                                    solicitud</button>
                                            </form>
                                        </div>
                                    @endif
                                    @if ($registration->status === 'paid' || $registration->status === 'pending' || $registration->status === 'accepted')
                                        @if ($registration->status === 'pending')
                                            <div class="col-sm">
                                                <form
                                                    action="{{ route('registrations.update-status', ['registration' => $registration]) }}"
                                                    method="POST"
                                                    onsubmit="return confirm('Seguro que quieres confirmar el pago?');">
                                                    <input type="hidden" name="action" value="pay">
                                                    @csrf
                                                    <button type="submit" class="btn btn-success btn-block">Confirmar
                                                        pago</button>
                                                </form>
                                            </div>
                                        @endif
                                        <div class="col-sm">
                                            <form
                                                action="{{ route('registrations.update-status', ['registration' => $registration]) }}"
                                                method="POST"
                                                onsubmit="return confirm('Seguro que quieres cancelar la compra?');">
                                                <input type="hidden" name="action" value="cancel">
                                                @csrf
                                                <button type="submit" class="btn btn-danger btn-block">Cancelar
                                                    compra</button>
                                            </form>
                                        </div>
                                    @endif
                                </div>
                            </x-modal>
                        </td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="mt-4">
        {{ $registrations->links() }}
    </div>

    <div class="modal fade" id="importModal" tabindex="-1" aria-labelledby="importModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="importModalLabel">Importar registros</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <p>Archivo csv con nombre, apellidos, email y tipo (asistente, invitado, ponente)</p>
                    <form id="importForm" method="POST" action="{{ route('registrations.import') }}"
                        enctype="multipart/form-data">
                        @csrf
                        <input type="hidden" name="product_id" value="{{ $product->id }}">
                        <div class="form-group">
                            <label for="importBills">Archivo</label>
                            <input type="file" class="form-control-file" id="importBills" name="import">
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="submit" form="importForm" class="btn btn-primary pull-right">Importar</button>
                </div>
            </div>
        </div>
    </div>
</div>
