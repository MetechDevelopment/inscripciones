@section('scripts_before')
    @php
        $checkoutAnalytics = [
            'payment_method_evento' => $checkout->method === 'card' ? 'tarjeta' : 'transferencia',
            'prod_name_evento' => transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', implode('|', $products['names'])),
            'prod_quantity_evento' => implode('|', $products['counts']),
            'prod_unitprice_evento' => implode('|', $products['prices']),
            'prod_totalamount_evento' => $checkout->amount,
            'prod_promo_evento' => $checkout->deals ? 1 : 0,
        ];
    @endphp
    <x-analytics :campaign="$checkout->campaign" :checkout="$checkoutAnalytics" />
@endsection
