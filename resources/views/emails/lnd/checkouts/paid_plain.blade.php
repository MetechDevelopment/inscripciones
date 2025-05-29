Estimad@ {{ $checkout->user->full_name }}

¡Bienvenido a la nueva edición de La Noche des Deporte!.

@if(!empty($checkout->registrations[0]->metadata['datosMenores']))
La reserva incluye tu plaza más tu/s acompañante/s:<br>
{{ $checkout->user->full_name }}
@foreach($checkout->registrations[0]->metadata['datosMenores'] as $minor)
{{ $minor['nombreMenor'] }}
@endforeach
@endif

Para acceder al evento deberás mostrar este correo electrónico como comprobante de tu reserva. El aforo es muy limitado por lo que se asignarán los asientos en función del orden de llegada al evento.

Para más información entra en la web oficial del evento https://www.lanochedeldeportemadrid.es/

Gracias,
MARCA

Más información: eventos@marca.com