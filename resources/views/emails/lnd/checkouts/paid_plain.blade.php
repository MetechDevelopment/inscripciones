Estimad@ {{ $checkout->user->full_name }}

Le confirmamos su asistencia al La Noche del Deporte, EL TOUR. El 19 de marzo a las 12:15 en Gran Teatro Caixa Bank Príncipe Pio. Cta. de San Vicente, 44, Moncloa - Aravaca, 28008 Madrid

Aquí tienes su entradas:</mj-text>
{{ route('tickets.show.registrations', ['checkout' => $checkout, 'token' => $checkout->token]) }}

A través del siguiente enlace podrá acceder a toda la información relativa al evento:
https://www.lanochedeldeportemadrid.es/

Incluir en mi calendario: {{ route('calendar.show', ['product' => $checkout->products[0]]) }}

Atentamente,
Expansión

Más información: eventos@marca.com