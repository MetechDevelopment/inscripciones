Estimad@ {{ $checkout->user->full_name }}

Hemos detectado que no se completó su registro tras su participación en la {{ $checkout->campaign->name }}

Es por ello por lo que le pedimos que, a la mayor brevedad posible, proceda a completar los datos en el link que encontrará más abajo para poder enviarle su factura.

{{ Config::get('app.url') }}checkouts/{{ $checkout->id }}?t={{ $checkout->token }}

Atentamente,

Expansión

Más información: inscripcioneseventos@unidadeditorial.es