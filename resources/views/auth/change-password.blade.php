@extends('layouts.public')

@section('content')
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header">Cambiar contraseña</div>
                <div class="card-body">
                    @if (session('status'))
                        <div class="alert alert-success" role="status">{{ session('status') }}</div>
                    @endif
                    <form method="POST" action="{{ route('account.password.update') }}">
                        @csrf
                        @method('PUT')
                        <div class="form-group">
                            <label for="current_password">Contraseña actual</label>
                            <input id="current_password" name="current_password" type="password"
                                class="form-control @error('current_password') is-invalid @enderror"
                                required autocomplete="current-password">
                            @error('current_password')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="form-group">
                            <label for="password">Nueva contraseña</label>
                            <input id="password" name="password" type="password"
                                class="form-control @error('password') is-invalid @enderror"
                                required minlength="8" maxlength="255" autocomplete="new-password">
                            @error('password')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="form-group">
                            <label for="password_confirmation">Confirmar nueva contraseña</label>
                            <input id="password_confirmation" name="password_confirmation" type="password"
                                class="form-control" required minlength="8" maxlength="255" autocomplete="new-password">
                        </div>
                        <button class="btn btn-primary" type="submit">Guardar contraseña</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
