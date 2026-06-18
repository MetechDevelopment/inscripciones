Estimad@ {{ $checkout->user->full_name }}

Te confirmamos que la documentación ha sido correctamente subida a la plataforma.

En relación con el proceso de pago:
- Si ya has realizado el pago (ya sea mediante tarjeta o transferencia sin necesidad de factura previa), la inscripción está completada. Recibirás la factura en breve.
- Si has solicitado el pago por transferencia con factura previa, recibirás la factura en los próximos días. Una vez la recibas, podrás efectuar el pago para completar definitivamente tu inscripción.
- Si has dejado el proceso de pago incompleto, puedes acceder de nuevo al siguiente enlace para finalizarlo:

{{ Config::get('app.url') }}checkouts/{{ $checkout->id }}?t={{ $checkout->token }}

Una vez completado el pago, la inscripción quedará formalizada y dará acceso al proceso de evaluación para el Ranking de las 100 Mejores Empresas para Trabajar.

Te recordamos que la inscripción no garantiza la inclusión en el ranking, sino que permite que la candidatura sea analizada y valorada por el equipo.

Quedamos a tu disposición para cualquier consulta o aclaración que puedas necesitar.

Atentamente,
ACTUALIDAD ECONÓMICA

Más información: mejoresempresas@actualidadeconomica.com