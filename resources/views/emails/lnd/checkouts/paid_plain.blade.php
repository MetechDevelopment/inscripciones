Estimad@ {{ $checkout->user->full_name }}

¡Bienvenido a la nueva edición de LA NOCHE DEL DEPORTE 2026!. Te confirmamos que tu inscripción se ha realizado con éxito.

@if (!empty($checkout->registrations[0]->metadata['datosMenores']))
    Te informamos que has inscrito a los siguientes acompañantes menores de edad:<br>
    @foreach ($checkout->registrations[0]->metadata['datosMenores'] as $minor)
        {{ $minor['nombreMenor'] }}
    @endforeach
@endif

Para acceder al evento deberás mostrar este correo electrónico como comprobante de tu inscripción.

Para más información entra en la web oficial del evento https://www.lanochedeldeportemadrid.es/

Gracias,
MARCA

Más información: eventos@marca.com
