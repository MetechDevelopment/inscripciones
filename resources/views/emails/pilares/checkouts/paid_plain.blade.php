Estimad@ {{ $checkout->user->full_name }}

Te damos la bienvenida a la {{ $checkout->campaign->name }}.

@if(empty($checkout->mode()['online']))
Aquí tienes tus entradas:
{{ route('tickets.show.checkout', ['checkout' => $checkout, 'token' => $checkout->token]) }}

Te esperamos el próximo 15 de diciembre en el Espacio Zenit (C/ Orense, 69. Madrid).
@endif

A través del siguiente enlace podrás ver toda la información relativa al evento:
https://pilaresdelasalud.unidadeditorial.es/3-edicion/

@if(!empty($checkout->mode()['online'])) Si no recuerdas tu contraseña de acceso, puedes recuperarla en el siguiente enlace:
https://inscripciones.unidadeditorial.es/password/reset
@endif

Incluir en mi calendario: {{ route('calendar.show', ['product' => $checkout->products[0]]) }}

Esperamos que disfrutes del evento,

Diario Médico

Más información: eventos@diariomedico.com