@extends('layouts.app')

@section('content')
    <div class="container-fluid">
        <h2>{{ $user->full_name }} <a class="pull-right btn btn-info text-light" title="editar"
                href="{{ route('users.edit', ['user' => $user]) }}" data-toggle="tooltip" data-placement="bottom">
                <i class="ion ion-edit"></i>
            </a></h2>

        <div class="card bg-white">

            <div class="card-body">
                <div class="table-responsive">
                    <table class="table ">
                        <tr>
                            <td>Email</td>
                            <td>{{ $user->email }}</td>
                        </tr>
                        <tr>
                            <td>Teléfono</td>
                            <td>{{ $user->phone }}</td>
                        </tr>
                        <tr>
                            <td>Empresa</td>
                            <td>{{ $user->company }}</td>
                        </tr>
                        <tr>
                            <td>Cargo</td>
                            <td>{{ $user->position }}</td>
                        </tr>
                    </table>
                </div>
            </div>
        </div>
        @can('manageTokens', $user)
        <div class="card bg-white mt-4">
            <div class="card-header">
                <h6 class="card-subtitle mb-2"><strong>Crear nuevo token</strong></h6>

                <form method="POST" action="{{ route('tokens.store', $user) }}">
                    @csrf
                    <div class="form-row align-items-center">
                        <div class="col-auto">
                            <div class="input-group input-group-sm">
                                <label for="tokenName">Nombre</label>
                                <input type="text" class="form-control input-sm ml-2" id="tokenName" name="name">
                            </div>
                        </div>
                        <div class="col-auto">
                            <button type="submit" class="btn btn-primary">Submit</button>
                        </div>
                    </div>
                </form>
            </div>

            <div class="card-body">
                @if (session('token'))
                    <div class="alert alert-success">
                        Por favor, copia tu nuevo token, por razones de seguridad, no podrás verlo de nuevo.<br>
                        <strong>
                            {{ session('token') }}
                        </strong>
                    </div>
                @endif
                <h5 class="card-title">Tokens</h5>
                <div class="table-responsive">
                    <table class="table ">
                        <thead>
                            <tr>
                                <th>Nombre</th>
                                <th>Último uso</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($user->tokens as $token)
                                <tr>
                                    <td>{{ $token->name }}</td>
                                    <td>
                                        {{ $token->last_used_at ?? '-' }}
                                    </td>
                                    <td>
                                        <form
                                            action="{{ route('tokens.destroy', [
                                                'user' => $user,
                                                'id' => $token->id,
                                            ]) }}"
                                            method="POST"
                                            onsubmit="return confirm('¿Seguro que quieres borrar el token?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-danger">Eliminar</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        @endcan
    </div>
@endsection
