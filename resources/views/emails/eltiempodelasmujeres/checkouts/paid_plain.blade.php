Estimad@ {{ $checkout->user->full_name }}

Te damos la bienvenida a {{ $checkout->campaign->name }}.

Aquí tienes tu entrada
{{ route('tickets.show.checkout', ['checkout' => $checkout, 'token' => $checkout->token]) }}

Te has inscrito a las siguientes actividades:

@foreach ($checkout->products as $product)
    {{ $product->start_date->format('H:i') }}h - {{ $product->name }}
@endforeach

A través del siguiente enlace podrás ver toda la información relativa al evento:
https://eltiempodelasmujeres.elmundo.es/

Incluir en mi calendario: {{ route('calendar.show', ['product' => $checkout->products[0]]) }}

Esperamos que disfrutes del evento,

El Mundo y Yo Dona

Más información: inscripciones.elmundo@unidadeditorial.es
