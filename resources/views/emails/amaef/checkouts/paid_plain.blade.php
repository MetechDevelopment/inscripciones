Estimad@ {{ $checkout->user->full_name }}

Le damos la bienvenida y le confirmamos la inscripción a {{ $checkout->campaign->name }}.

A través del siguiente enlace podrá acceder a toda la información relativa al evento:
https://convenciones.amaef.es/

Incluir en mi calendario: {{ route('calendar.show', ['product' => $checkout->products[0]]) }}

Atentamente,
AMAEF

Más información: convencionamaef@amaef.es
