Estimad@ {{ $checkout->user->full_name }}

Te damos la bienvenida al {{ $checkout->campaign->name }}.

@if (empty($checkout->mode()['online']))
    Aquí tienes tu entrada:
    {{ route('tickets.show.checkout', ['checkout' => $checkout, 'token' => $checkout->token]) }}
@elseif(empty($checkout->mode()['presencial']))
    Información del streaming en la web del evento.
@else
    Aquí tienes tu entrada:
    {{ route('tickets.show.checkout', ['checkout' => $checkout, 'token' => $checkout->token]) }}

    Información del streaming en la web del evento.
@endif

A través del siguiente enlace podrás ver toda la información relativa al evento:
https://congresointernacional.telva.com/

Incluir en mi calendario: {{ route('calendar.show', ['product' => $checkout->products[0]]) }}

Esperamos que disfrutes de esta interesante jornada,

Telva

Más información: inscripciones.telva@unidadeditorial.es
