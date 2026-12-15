Estimad@ {{ $checkout->user->full_name }}

Le damos la bienvenida a {{ $checkout->campaign->name }}.

Le esperamos en la entrada de la Galería de las Colecciones Reales a las 18:30 horas. El parking público más cercano es “Plaza de Oriente”.

Aquí tienes sus entradas:</mj-text>
{{ route('tickets.show.registrations', ['checkout' => $checkout, 'token' => $checkout->token]) }}

A través del siguiente enlace podrá acceder a toda la información relativa al evento:
https://empresasquevanmasalla.expansion.com/

Incluir en mi calendario: {{ route('calendar.show', ['product' => $checkout->products[0]]) }}

Atentamente,
Expansión

Más información: inscripcioneseventos@unidadeditorial.es
