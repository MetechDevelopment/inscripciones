Estimad@ {{ $checkout->user->full_name }}

Le damos la bienvenida al encuentro {{ $checkout->campaign->name }}.

@if (empty($checkout->mode()['online']))
    Aquí tiene sus entradas:
    {{ route('tickets.show.checkout', ['checkout' => $checkout, 'token' => $checkout->token]) }}
@endif

@if (!empty($checkout->mode()['online']))
    En el siguiente enlace podrá seguir la jornada online:<br>
    <a href="https://youtube.com/live/sb9EXHcGfG8?feature=share">https://youtube.com/live/sb9EXHcGfG8?feature=share</a>
@endif

A través del siguiente enlace podrás ver toda la información relativa al evento:
https://visionarios.diariomedico.com

Incluir en mi calendario: {{ route('calendar.show', ['product' => $checkout->products[0]]) }}

Esperamos que disfrutes del evento,

Diario Médico - Correo Farmacéutico

Más información: inscripcioneseventos@unidadeditorial.es
