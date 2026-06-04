Estimad@ {{ $checkout->user->full_name }}

Te confirmamos que la documentación ha sido correctamente subida a la plataforma.

Para finalizar el proceso de inscripción, es necesario completar el pago a través del siguiente enlace:

{{ Config::get('app.url') }}checkouts/{{ $checkout->id }}?t={{ $checkout->token }}

Una vez realizado el pago, la inscripción quedará formalizada y dará acceso al proceso de evaluación para el ranking de las 100 Mejores Empresas para Trabajar.

Te recordamos que esta no garantiza la inclusión en el ranking, sino que permite que la candidatura sea analizada y valorada por el equipo.

Quedamos a tu disposición para cualquier consulta.

Atentamente,
ACTUALIDAD ECONÓMICA

Más información: mejoresempresas@actualidadeconomica.com