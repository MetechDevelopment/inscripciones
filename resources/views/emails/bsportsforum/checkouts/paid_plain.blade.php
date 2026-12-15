Estimad@ {{ $checkout->user->full_name }}

Le damos la bienvenida a {{ $checkout->campaign->name }}.

Aquí tienes sus entradas:</mj-text>
{{ route('tickets.show.registrations', ['checkout' => $checkout, 'token' => $checkout->token]) }}

A través del siguiente enlace podrá acceder a toda la información relativa al evento:
https://www.businessandsportforum.com/

Incluir en mi calendario: {{ route('calendar.show', ['product' => $checkout->products[0]]) }}

Atentamente,
Expansión y MARCA

Más información: inscripcioneseventos@unidadeditorial.es
