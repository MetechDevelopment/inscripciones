Estimad@ {{ $checkout->user->full_name }}

Te damos la bienvenida aal encuentro {{ $checkout->campaign->name }}.

@if(empty($checkout->mode()['online']))
Aquí tienes tus entradas:
{{ route('tickets.show.checkout', ['checkout' => $checkout, 'token' => $checkout->token]) }}

Te esperamos el próximo 20 de noviembre a las 16:00 horas en el Real Teatro de Retiro, ubicado en la plaza de Daoiz y Velarde, nº4 de Madrid.
@endif

A través del siguiente enlace podrás ver toda la información relativa al evento:
https://visionarios.diariomedico.com

@if(!empty($checkout->mode()['online'])) Si no recuerdas tu contraseña de acceso, puedes recuperarla en el siguiente enlace:
https://inscripciones.unidadeditorial.es/password/reset
@endif

Incluir en mi calendario: {{ route('calendar.show', ['product' => $checkout->products[0]]) }}

Esperamos que disfrutes del evento,

Diario Médico - Correo Farmacéutico

Más información: visionarios@diariomedico.com