Estimad@ {{ $checkout->user->full_name }}

Hemos detectado que no se completó su registro tras su solicitud de acceso al proceso de evaluación para el ranking de las 100 Mejores Empresas para Trabajar.

Es por ello por lo que le pedimos que, a la mayor brevedad posible, proceda a completar los datos en el link que encontrará más abajo para poder enviarle su factura.

{{ Config::get('app.url') }}checkouts/{{ $checkout->id }}?t={{ $checkout->token }}

Atentamente,

ACTUALIDAD ECONÓMICA

Más información: mejoresempresas@actualidadeconomica.com