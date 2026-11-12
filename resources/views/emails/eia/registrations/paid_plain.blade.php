Estimad@ {{ $registration->user->full_name }}

Le damos la bienvenida al {{ $registration->product->name }}.

Puede descargar su entrada desde el siguiente enlace:
{{ route('tickets.show', [$registration, $registration->unique_id]) }}

Acceda a toda la información relativa al evento en:
https://www.iaexpansion.com/

Incluir en mi calendario: {{ route('calendar.show', ['product' => $registration->product]) }}

Esperamos que disfrute del evento,
Expansión

Más información: inscripcioneseventos@unidadeditorial.es