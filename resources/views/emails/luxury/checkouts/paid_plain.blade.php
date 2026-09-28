Estimad@ {{ $checkout->user->full_name }}

Le damos la bienvenida a la {{ $checkout->campaign->name }}.

@if ($registrations->isNotEmpty())
@foreach ($registrations as $registration)
Copia el código {{ $registration->paid_code }} y pégalo en el enlace para completar tu compra:
https://compra.expansion.com/compras/lite/buy/offer/qQbzISAjDNA

@endforeach
@endif

Incluir en mi calendario: {{ route('calendar.show', ['product' => $checkout->products[0]]) }}

Atentamente,
Expansión

Más información: inscripcioneseventos@unidadeditorial.es