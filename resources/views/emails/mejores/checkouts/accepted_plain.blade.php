Estimad@ {{ $checkout->user->full_name }}

Nos complace informarte de que los datos y la documentación han sido correctamente cargados en la plataforma.

Te recordamos que el proceso de inscripción queda completado una vez realizado el pago. En caso de haberlo efectuado ya, recibirás en breve un correo de confirmación. Si el pago quedara pendiente, puedes finalizar el proceso a través del siguiente enlace:

{{ Config::get('app.url') }}checkouts/{{ $checkout->id }}?t={{ $checkout->token }}

La inscripción da acceso al proceso de evaluación para el ranking de las 100 Mejores Empresas para Trabajar. Te recordamos que esta no garantiza la inclusión en el ranking, sino que permite que la candidatura sea analizada y valorada por el equipo.

Quedamos a tu disposición para cualquier consulta o aclaración que puedas necesitar.

Atentamente,
ACTUALIDAD ECONÓMICA

Más información: mejoresempresas@actualidadeconomica.com