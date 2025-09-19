<div class="table-responsive">
    <div class="toolbar d-flex mb-4 justify-content-between">
        <div>
            <button type="button" class="btn btn-light" data-toggle="modal" data-target="#importModal">
                Importar <i class="lni lni-upload"></i>
            </button>
            <button type="button" class="btn btn-light" wire:click="exportRegistrations">Exportar <i
                    class="lni lni-download"></i>
            </button>
            <div class="dropdown d-inline">
                <button class="btn btn-secondary dropdown-toggle" type="button" data-toggle="dropdown"
                    aria-expanded="false">
                    Filtrar por estado
                </button>
                <div class="dropdown-menu">
                    <button type="button" class="dropdown-item" wire:click="setStatus('')">Todos</button>
                    <button type="button" class="dropdown-item" wire:click="setStatus('new')">Nuevas</button>
                    <button type="button" class="dropdown-item" wire:click="setStatus('accepted')">Aceptadas</button>
                    <button type="button" class="dropdown-item" wire:click="setStatus('pending')">Pendientes</button>
                    <button type="button" class="dropdown-item" wire:click="setStatus('paid')">Pagadas</button>
                    <button type="button" class="dropdown-item" wire:click="setStatus('denied')">Denegadas</button>
                    <button type="button" class="dropdown-item" wire:click="setStatus('cancelled')">Canceladas</button>
                    <button type="button" class="dropdown-item" wire:click="setStatus('verified')">Verificadas</button>
                </div>
            </div>
            <div class="dropdown d-inline">
                <button class="btn btn-secondary dropdown-toggle" type="button" data-toggle="dropdown"
                    aria-expanded="false">
                    Filtrar por tipo
                </button>
                <div class="dropdown-menu">
                    <button type="button" class="dropdown-item" wire:click="setType('')">Todos</button>
                    @foreach ($types as $type)
                        <button type="button" class="dropdown-item"
                            wire:click="setType('{{ $type }}')">{{ $type }}</button>
                    @endforeach
                </div>
            </div>
            @if (count($selectedRegistrations))
                <div class="dropdown d-inline">
                    <button class="btn btn-primary dropdown-toggle" type="button" data-toggle="dropdown"
                        aria-expanded="false">
                        <i class="ion ion-gear-a" aria-hidden="true"></i>
                    </button>
                    <div class="dropdown-menu">
                        <button type="button" class="dropdown-item" wire:click="acceptRegistrations"
                            onclick="return confirm('Seguro que quieres aceptar los {{ count($selectedRegistrations) }} registros seleccionados?');">
                            Confirmar {{ count($selectedRegistrations) }} solicitudes
                        </button>
                        <button type="button" class="dropdown-item" wire:click="denyRegistrations"
                            onclick="return confirm('Seguro que quieres denegar los {{ count($selectedRegistrations) }} registros seleccionados?');">
                            Denegar {{ count($selectedRegistrations) }} solicitudes
                        </button>
                    </div>
                </div>
            @endif
            @if ($product->registrations->count() > 0 && $product->price > 0)
                <button type="button" class="btn btn-danger" data-toggle="modal" data-target="#claim">Reclamar no
                    pagados</button>
                <x-modal :id="'claim'" :title="'Reclamar pendientes de pago'" :footer="''">
                    <p>¿Seguro que quieres mandar un email para reclamar el pago a TODOS los pendientes?</p>
                    <p class="text-danger"><strong>Recuerda completar las invitaciones antes de usar esta
                            función.</strong>
                    </p>
                    <p><a href="{{ route('emails.claim', ['product' => $product]) }}" class="btn btn-success">Enviar
                            reclamacion de pago</a></p>
                </x-modal>
            @endif
        </div>
        <div>
            {{-- {{ $registrations->links() }} --}}
            <input type="search" wire:model="search" class="form-control" placeholder="Buscar...">
        </div>
    </div>
    <table class="table">
        <thead>
            <tr>
                <th>
                    <input type="checkbox" wire:model="selectedAllRegistrations">
                </th>
                <th>Tipo</th>
                <th>Status</th>
                <th>Fecha Insc./Pago</th>
                @if ($product->price > 0)
                    <th>Precio</th>
                @endif
                <th>Nombre</th>
                <th>Empresa</th>
                <th>Contacto</th>
                <th></th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($registrations as $index => $registration)
                <tr wire:key="{{ $registration->id }}">
                    <td>
                        <input type="checkbox" wire:model="selectedRegistrations" value="{{ $registration->id }}">
                    </td>
                    <td>
                            {{ $registration->type }}
                    </td>
                    <td>
                        <x-badge :value="$registration->status" />
                    </td>
                    <td>
                        {{ !empty($registration->checkout->paid_at)
                            ? $registration->checkout->paid_at->translatedFormat('d M Y H:i')
                            : $registration->created_at->translatedFormat('d M Y H:i') }}
                    </td>
                    @if ($product->price > 0)
                        <td>{{ !empty($registration->checkout->amount) ? $registration->checkout->amount / $registration->checkout->registrations->count() . '€' : '' }}
                        </td>
                    @endif
                    <td>
                        @if ($registration->user->status === 'canapero')
                            <button type="button" class="btn btn-danger" data-toggle="tooltip" data-placement="top"
                                title="Canapero"
                                onclick="confirm('Vas a quitarle el status de canapero al usuario, ¿estás seguro?') || event.stopImmediatePropagation()"
                                wire:click="removeCanapero({{ $registration->user->id }})">
                                {{ $registration->user->full_name }}
                            </button>
                        @else
                            {{ $registration->user->full_name }}
                        @endif
                    </td>
                    <td>{{ $registration->user->company }}<br><small>{{ $registration->user->position }}</small></td>
                    <td><small>{{ $registration->user->email }}<br>{{ $registration->user->phone }}</small></td>
                    <td>
                        {{ $registration->promo }}
                        {{ !empty($registration->metadata['entourage']) ? count($registration->metadata['entourage']) . ' acompañates' : '' }}
                        @if ($registration->checkout->invoice && $registration->checkout->invoice->number)
                            factura: {{ $registration->checkout->invoice->number }}
                        @endif
                        @if (!empty($registration->metadata))
                            <button type="button" class="btn btn-secondary btn-sm" data-toggle="modal" data-target="#metadataModal">
                                + datos
                            </button>
<div class="modal fade" id="metadataModal" tabindex="-1" aria-labelledby="metadataModalLabel" aria-hidden="true">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="metadataModalLabel">Otros datos</h5>
        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true">&times;</span>
        </button>
      </div>
      <div class="modal-body">
                            @foreach ($registration->metadata as $key => $value)
                            @if(is_string($value))
                            <p><strong>{{ucfirst($key)}}</strong>: {{$value}}</p>
                            @endif
                            @endforeach
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>
                        @endif
                    </td>
                    <td>
                        <a href="#0" data-toggle="modal" data-target="#actionsModal{{ $index }}">
                            <i class="ion ion-gear-a" aria-hidden="true"></i>
                        </a>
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
                                <div class="col-sm">
                                    <form action="{{ route('users.canapero', ['user' => $registration->user_id]) }}"
                                        method="POST"
                                        onsubmit="return confirm('Seguro que quieres marcar a este usuario como canapero?');">
                                        @csrf
                                        <button type="submit" class="btn btn-danger btn-block">Marcar como
                                            canapero</button>
                                    </form>
                                </div>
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
                            <div class="row">
                                {{-- @if ($registration->status !== 'paid' && $registration->status !== 'accepted' && $registration->status !== 'pending') --}}
                                {{--     <div class="col-sm"> --}}
                                {{--         <form --}}
                                {{--             action="{{ route('registrations.update-status', ['registration' => $registration]) }}" --}}
                                {{--             method="POST" --}}
                                {{--             onsubmit="return confirm('Seguro que quieres aceptar la inscripción?');"> --}}
                                {{--             @if ($product->price > 0) --}}
                                {{--                 <input type="hidden" name="action" value="accept"> --}}
                                {{--             @else --}}
                                {{--                 <input type="hidden" name="action" value="pay"> --}}
                                {{--             @endif --}}
                                {{--             @csrf --}}
                                {{--             <button type="submit" class="btn btn-success btn-block">Confirmar --}}
                                {{--                 solicitud</button> --}}
                                {{--         </form> --}}
                                {{--     </div> --}}
                                {{-- @endif --}}
                                @if ($registration->checkout->amount > 0 && ($registration->status === 'new' || $registration->status === 'accepted'))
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
                                {{-- @if ($registration->status === 'new') --}}
                                {{--     <div class="col-sm"> --}}
                                {{--         <form --}}
                                {{--             action="{{ route('registrations.update-status', ['registration' => $registration]) }}" --}}
                                {{--             method="POST" --}}
                                {{--             onsubmit="return confirm('Seguro que quieres denegar la inscripción?');"> --}}
                                {{--             <input type="hidden" name="action" value="deny"> --}}
                                {{--             @csrf --}}
                                {{--             <button type="submit" class="btn btn-danger btn-block">Denegar --}}
                                {{--                 solicitud</button> --}}
                                {{--         </form> --}}
                                {{--     </div> --}}
                                {{-- @endif --}}
                                @if (
                                    $registration->checkout->amount > 0 &&
                                        ($registration->status === 'paid' ||
                                            $registration->status === 'pending' ||
                                            $registration->status === 'accepted'))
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
                                        <div class="col-sm">
                                            <form
                                                action="{{ route('registrations.force-bill', ['invoice' => $registration->checkout->invoice]) }}"
                                                method="POST"
                                                onsubmit="return confirm('Seguro que quieres facturar esta compra?');">
                                                @csrf
                                                <button type="submit" class="btn btn-warning btn-block">Facturar
                                                    compra</button>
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
                    <p>
                        Archivo csv con los siguientes campos: name, last_name, email y type
                        (posibles valores: asistente, invitado, vip o
                        ponente).<br>
                        Admite mas columnas, que se almacenarán como metadatos.</p>
                    <p>
                        <strong>Ejemplo</strong><br>
                        <code>
                            name,last_name,email,type,mesa<br>
                            Juan,Pérez,email@ue.es,asistente,1
                        </code>
                    </p>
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
