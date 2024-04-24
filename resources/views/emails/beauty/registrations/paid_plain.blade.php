Estimad@ {{ $registration->user->full_name }}

Te damos la bienvenida al {{ $registration->campaign->name }}.

Aquí tienes tu entrada:
{{ route('tickets.show.checkout', ['checkout' => $registration->checkout, 'token' => $registration->checkout->token]) }}

A través del siguiente enlace podrás ver toda la información relativa al evento:
https://beautyday.telva.com/

Incluir en mi calendario: {{ route('calendar.show', ['product' => $registration->product]) }}

Esperamos que disfrutes de esta interesante jornada,

Telva

Más información: inscripciones.telva@unidadeditorial.es