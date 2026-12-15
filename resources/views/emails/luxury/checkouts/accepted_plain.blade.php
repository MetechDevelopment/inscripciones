Estimad@ {{ $checkout->user->full_name }}

Su reserva ha sido confirmada
Para proceder al pago, haga click en el siguiente enlace:

{{ route('checkouts', ['checkout' => $checkout, 't' => $checkout->token]) }}

Atentamente,

Expansión

Más información: inscripcioneseventos@unidadeditorial.es
