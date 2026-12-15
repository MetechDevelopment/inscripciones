@guest
    <footer class="mb-5 mt-5">
        <div class="container">
            <div class="row align-self-end">
                <div class="col-12 col-md-6 text-md-left text-center">
                    &copy;{{ date('Y') }} Unidad Editorial S.A.
                </div>
                <div class="col-12 col-md-6">
                    <ul class="list-inline text-sm-right text-center">
                        @if (isset($checkout))
                            <li class="list-inline-item">
                                <a class="text-xs-center" target="_blank" href="{{ route('terminos-y-condiciones', ['c' => $checkout->campaign->public_id]) }}">Términos
                                    y condiciones</a>
                            </li>
                        @endif
                        <li class="list-inline-item"><a class="text-xs-center" href="javascript:Didomi.preferences.show()">Politica de cookies</a></li>
                    </ul>
                </div>
            </div>
        </div>
    </footer>
@endguest

@yield('scripts')
