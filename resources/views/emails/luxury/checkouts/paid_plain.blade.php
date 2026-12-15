Estimad@ {{ $checkout->user->full_name }}

Le damos la bienvenida a la {{ $checkout->campaign->name }}.

@if ($registrations->isNotEmpty())
    Cada inscripción incluye una suscripción anual a Expansión, valorada en 119 €.
    Utiliza el código de activación correspondiente para activar tu suscripción y disfruta durante un año de toda la información y el análisis de
    Expansión:

    @foreach ($registrations as $registration)
        Código de activación: {{ $registration->paid_code }}
    @endforeach

    Activa cada suscripción aquí con su código correspondiente:
    https://compra.expansion.com/compras/lite/buy/offer/qQbzISAjDNA
@endif

Incluir en mi calendario: {{ route('calendar.show', ['product' => $checkout->products[0]]) }}

Atentamente,
Expansión

Más información: inscripcioneseventos@unidadeditorial.es
