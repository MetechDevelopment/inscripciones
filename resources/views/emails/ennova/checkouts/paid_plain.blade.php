Estimad@ {{ $checkout->user->full_name }}

Te damos la bienvenida a la {{ $checkout->campaign->name }}.

@if (empty($checkout->mode()['online']))
    Aquí tienes tus entradas:
    {{ route('tickets.show.checkout', ['checkout' => $checkout, 'token' => $checkout->token]) }}

    Te esperamos el próximo 1 de octubre en el Espacio Ventas, ubicado en la calle Alcalá 182 de Madrid.
@endif

A través del siguiente enlace podrás ver toda la información relativa al evento:
https://ennovahealthday.diariomedico.com

Incluir en mi calendario: {{ route('calendar.show', ['product' => $checkout->products[0]]) }}

Esperamos que disfrutes del evento,

Diario Médico

Más información: ennovahealthday@diariomedico.com
