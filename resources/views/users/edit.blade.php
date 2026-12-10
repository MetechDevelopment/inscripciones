@extends('layouts.app')

@section('content')
    <div class="container-fluid">
        <h2>Editar Usuario</h2>

        <div class="card bg-white">
            <div class="card-body">
                <form action="{{ route('users.update', ['user' => $user]) }}" method="POST">
                    @method('PUT')
                    @csrf
                    <div class="form-row mb-4">
                        <div class="col-5">
                            <label for="name">Nombre</label>
                            <input type="text" id="name" name="name" autofocus required
                                class="form-control form-control-lg {{ $errors->has('name') ? 'is-invalid' : '' }}"
                                value="{{ $user->name }}">
                            @if ($errors->has('name'))
                                <div class="invalid-feedback">{{ $errors->first('name') }}</div>
                            @endif
                        </div>
                        <div class="col-5">
                            <label for="last_name">Apellidos</label>
                            <input type="text" id="last_name" name="last_name" required
                                class="form-control form-control-lg {{ $errors->has('last_name') ? 'is-invalid' : '' }}"
                                value="{{ $user->last_name }}">
                            @if ($errors->has('last_name'))
                                <div class="invalid-feedback">{{ $errors->first('last_name') }}</div>
                            @endif
                        </div>
                        <div class="col-2">
                            <label for="tax_id">DNI</label>
                            <input type="text" id="tax_id" name="tax_id"
                                class="form-control form-control-lg {{ $errors->has('tax_id') ? 'is-invalid' : '' }}"
                                value="{{ $user->tax_id }}">
                            @if ($errors->has('tax_id'))
                                <div class="invalid-feedback">{{ $errors->first('tax_id') }}</div>
                            @endif
                        </div>
                    </div>


                    <div class="form-row mb-4">
                        <div class="col-5">
                            <label for="email">Email</label>
                            <input type="email" id="email" name="email" required
                                class="form-control form-control-lg {{ $errors->has('email') ? 'is-invalid' : '' }}"
                                value="{{ $user->email }}">
                            @if ($errors->has('email'))
                                <div class="invalid-feedback">{{ $errors->first('email') }}</div>
                            @endif
                        </div>
                        <div class="col-4">
                            <label for="phone">Teléfono</label>
                            <input type="text" id="phone" name="phone"
                                class="form-control form-control-lg {{ $errors->has('phone') ? 'is-invalid' : '' }}"
                                value="{{ $user->phone }}">
                            @if ($errors->has('phone'))
                                <div class="invalid-feedback">{{ $errors->first('phone') }}</div>
                            @endif
                        </div>
                        @if ($canSetPassword)
                            <div class="col-3">
                                <label for="password">Contraseña</label>
                                <input type="password" id="password" name="password" minlength="8" maxlength="255"
                                    autocomplete="new-password" {{ $user->role === 'customer' ? 'required' : '' }}
                                    class="form-control form-control-lg {{ $errors->has('password') ? 'is-invalid' : '' }}">
                                @if ($errors->has('password'))
                                    <div class="invalid-feedback">{{ $errors->first('password') }}</div>
                                @endif
                            </div>
                            <div class="col-3">
                                <label for="password_confirmation">Confirmar contraseña</label>
                                <input type="password" id="password_confirmation" name="password_confirmation"
                                    autocomplete="new-password" class="form-control form-control-lg">
                            </div>
                        @endif
                    </div>

                    <div class="form-row mb-4">

                        <div class="col-5">
                            <label for="company">Empresa</label>
                            <input type="text" id="company" name="company"
                                class="form-control form-control-lg {{ $errors->has('company') ? 'is-invalid' : '' }}"
                                value="{{ $user->company }}">
                            @if ($errors->has('company'))
                                <div class="invalid-feedback">{{ $errors->first('company') }}</div>
                            @endif
                        </div>
                        <div class="col-5">
                            <label for="position">Cargo</label>
                            <input type="text" id="position" name="position"
                                class="form-control form-control-lg {{ $errors->has('position') ? 'is-invalid' : '' }}"
                                value="{{ $user->position }}">
                            @if ($errors->has('position'))
                                <div class="invalid-feedback">{{ $errors->first('position') }}</div>
                            @endif
                        </div>
                        <div class="col-2">
                            <label for="role">Rol</label>
                            @if (Auth::user()->role === 'financial')
                                <p class="form-control-plaintext">Asistente</p>
                            @else
                                <select id="role" name="role" class="custom-select form-control-lg" required
                                    onchange="window.location.href = '{{ route('users.edit', $user) }}?role=' + this.value">
                                    @foreach (array_unique([$user->role, 'customer', 'admin']) as $option)
                                        @continue($option === 'admin' && $user->role === 'customer' && Auth::user()->role !== 'superadmin')
                                        <option value="{{ $option }}" {{ $role === $option ? 'selected' : '' }}>
                                            {{ $option === 'customer' ? 'Asistente' : ucfirst($option) }}
                                        </option>
                                    @endforeach
                                </select>
                                <small class="form-text text-muted">Cambiar el rol recarga el formulario.</small>
                            @endif
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary pull-right">Guardar</button>
                    @if (Auth::user()->can('delete', $user) && ! $user->registrations->count())
                        <button type="button" class="btn btn-danger" data-toggle="modal" data-target="#deleteModal">
                            Eliminar
                        </button>
                    @endif
                </form>
            </div>
        </div>
    </div>
    @can('delete', $user)
    <x-modal :id="'deleteModal'" :title="'Eliminar usuario'" :footer="''">
        <p>¿Seguro que quieres eliminar el usuario "{{ $user->full_name }}"?</p>
        <form action="{{ route('users.destroy', ['user' => $user]) }}" method="POST">
            @csrf
            @method('delete')
            <button type="submit" class="btn btn-danger pull-right">Eliminar</button>
        </form>
    </x-modal>
    @endcan
@endsection
