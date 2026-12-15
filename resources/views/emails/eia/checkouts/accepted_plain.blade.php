Estimad@ {{ $checkout->user->full_name }}

Le recordamos que para poder asistir a este encuentro, debe proceder al pago haciendo click en el siguiente enlace:

{{ route('checkouts', ['checkout' => $checkout, 't' => $checkout->token]) }}

Atentamente,

Expansión

Más información: inscripcioneseventos@unidadeditorial.es