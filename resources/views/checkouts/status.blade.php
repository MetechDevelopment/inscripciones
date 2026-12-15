@extends('layouts.public')

@section('content')
    <section class="container py-4">
        <h1>{{ $checkout->status === 'pending' ? 'Tu pago está pendiente' : 'Tu compra ya está pagada' }}</h1>
        <p>Compra #{{ $checkout->public_id }} · {{ number_format($checkout->amount, 2, ',', '.') }} €</p>
        @if ($checkout->status === 'pending')
            <p>{{ $checkout->method === 'transfer' ? 'Consulta las instrucciones de transferencia que recibiste por correo.' : 'Estamos pendientes de la confirmación del pago.' }}</p>
        @else
            <p>Consulta el correo de confirmación para ver las indicaciones de acceso a tu evento.</p>
        @endif
        <p>Si necesitas ayuda, escribe a <a href="mailto:{{ $checkout->campaign->from_address }}">{{ $checkout->campaign->from_address }}</a>.</p>
    </section>
@endsection
