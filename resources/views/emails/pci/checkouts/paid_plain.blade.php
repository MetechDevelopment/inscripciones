Estimado/a {{ $checkout->user->full_name }}:
¡Gracias por inscribirte en el III Congreso Técnico Nacional de Protección Contra Incendios!
Nos complace confirmar tu registro para el evento, que se celebrará los días 26 y 27 de febrero de 2025 en el Pabellón de Convenciones de la Casa de Campo.
A continuación, encontrarás los detalles de tu registro:

- Nombre: {{ $checkout->user->full_name }}
- Empresa: {{ $checkout->user->company }}
{{ $checkout->registrations()->first()->type !== 'asistente' ? '- Tipo de entrada: VIP': '' }}

No olvide llevar su acreditación electrónica para poder acceder al recinto.
{{ route('tickets.show.registrations', ['checkout' => $checkout, 'token' => $checkout->token]) }}

Te mantendremos informado/a sobre las novedades y próximos pasos.
Mientras tanto, si tienes alguna pregunta, no dude en contactarnos en congresopci@expomark.es

Incluir en mi calendario: {{ route('calendar.show', ['product' => $checkout->products[0]]) }}

Estamos deseando contar con tu presencia.
Atentamente,
Secretaría Técnica del Congreso

Más información: congresopci@expomark.es