Estimad@ {{ $checkout->user->full_name }}

Le damos la bienvenida a {{ $checkout->campaign->name }}.

A través del siguiente enlace podrá acceder a toda la información relativa al evento:
https://convencion-amaef.pages.dev/

Incluir en mi calendario: {{ route('calendar.show', ['product' => $checkout->products[0]]) }}

Atentamente,
AMAEF

Más información: convencionamaef@amaef.es