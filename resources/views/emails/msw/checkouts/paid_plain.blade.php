Estimad@ {{ $checkout->user->full_name }}

¡Bienvenido a la nueva edición de MARCA SPORT WEEKEND 2024. Te confirmamos que tu reserva a “{{ $checkout->products[0]->name }}” se ha realizado con
éxito. @if (!empty($checkout->registrations[0]->metadata['entourage']))
    La reserva incluye tu plaza más tu/s acompañante/s: {{ implode(', ', $checkout->registrations[0]->metadata['entourage']) }}.
@endif

Para acceder al evento deberás mostrar este correo electrónico como comprobante de tu reserva. El aforo es muy limitado por lo que se asignarán los
asientos en función del orden de llegada al evento. Para más información entra en la web oficial del evento https://sportweekend.com

Gracias,
MARCA

Más información: eventos@marca.com
