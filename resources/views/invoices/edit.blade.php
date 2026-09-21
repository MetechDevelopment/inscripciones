@extends('layouts.app')

@section('content')
    <div class="container-fluid">
        <h2>Editar datos de facturación</h2>

        @if(session()->has('danger'))
            <div class="alert alert-danger">
                {!! session()->get('danger') !!}
            </div>
        @endif

        @php $address = $invoice->address; @endphp

        <div class="card bg-white mb-4">
            <div class="card-header">Datos de la compra</div>
            <div class="card-body">
                <p class="mb-1">
                    <strong>Usuario:</strong> {{ $invoice->checkout->user->full_name }}
                    &lt;<a href="mailto:{{ $invoice->checkout->user->email }}">{{ $invoice->checkout->user->email }}</a>&gt;
                </p>
                <p class="mb-1">
                    <strong>Productos:</strong>
                    @foreach ($invoice->checkout->products->groupBy('id') as $product)
                        {{ $invoice->checkout->productQuantity($product[0]->id) }} x {{ $product[0]->name }}
                        <span class="text-uppercase">{{ $product[0]->mode }}</span>@if(!($loop->last)), @endif
                    @endforeach
                </p>
                <p class="mb-1">
                    <strong>Importe:</strong> {{ $invoice->checkout->amount }} €
                    <span class="badge badge-info">{{ $invoice->checkout->method == 'card' ? 'Tarjeta' : 'Transferencia' }}
                        {{ $invoice->checkout->id }}</span>
                </p>
                <p class="mb-0">
                    <strong>Fecha de compra:</strong> {{ $invoice->checkout->created_at->format('d-m-Y / H:i:s') }}
                </p>
            </div>
        </div>

        <div class="card bg-white">
            <div class="card-header">Datos de facturación</div>
            <div class="card-body">
                <form method="POST" action="{{ route('invoices.update', ['invoice' => $invoice]) }}">
                    @csrf
                    @method('PUT')

                    <div class="form-group row">
                        <label for="name" class="col-md-4 col-form-label text-md-right">{{ __('Pagador') }}</label>

                        <div class="col-md-8">
                            <input id="name" type="text"
                                class="form-control @error('name') is-invalid @enderror" name="name"
                                value="{{ old('name', $address->name) }}" autocomplete="name">

                            @error('name')
                                <span class="invalid-feedback" role="alert">
                                    <strong>{{ $message }}</strong>
                                </span>
                            @enderror
                        </div>
                    </div>

                    <div class="form-group row">
                        <label for="tax_id"
                            class="col-md-4 col-form-label text-md-right">{{ __('DNI') }}</label>

                        <div class="col-md-3">
                            <select class="custom-select @error('tax_type') is-invalid @enderror" id="tax_type"
                                name="tax_type">
                                <option disabled value {{ old('tax_type', $address->tax_type) ? '' : 'selected' }}> -- Tipo de documento -- </option>
                                <option value="NIF" {{ old('tax_type', $address->tax_type) === 'NIF' ? 'selected' : '' }}>NIF
                                </option>
                                <option value="NIE" {{ old('tax_type', $address->tax_type) === 'NIE' ? 'selected' : '' }}>NIE
                                </option>
                                <option value="CIF" {{ old('tax_type', $address->tax_type) === 'CIF' ? 'selected' : '' }}>CIF
                                </option>
                                <option value="Pasaporte"
                                    {{ old('tax_type', $address->tax_type) === 'Pasaporte' ? 'selected' : '' }}>Pasaporte
                                </option>
                                <option value="Extranjero"
                                    {{ old('tax_type', $address->tax_type) === 'Extranjero' ? 'selected' : '' }}>
                                    Extranjero</option>
                            </select>

                            @error('tax_type')
                                <span class="invalid-feedback" role="alert">
                                    <strong>{{ $message }}</strong>
                                </span>
                            @enderror
                        </div>

                        <div class="col-md-5">
                            <input id="tax_id" type="text"
                                class="form-control @error('tax_id') is-invalid @enderror" name="tax_id"
                                value="{{ old('tax_id', $address->tax_id) }}" autocomplete="tax_id"
                                maxlength="32" placeholder="Sin guiones: A12345678">

                            @error('tax_id')
                                <span class="invalid-feedback" role="alert">
                                    <strong>{{ $message }}</strong>
                                </span>
                            @enderror
                        </div>
                    </div>

                    <div class="form-group row">
                        <label for="street"
                            class="col-md-4 col-form-label text-md-right">{{ __('Dirección') }}</label>

                        <div class="col-md-8">
                            <input id="street" type="text"
                                class="form-control @error('street') is-invalid @enderror" name="street"
                                value="{{ old('street', $address->street) }}" autocomplete="street">

                            @error('street')
                                <span class="invalid-feedback" role="alert">
                                    <strong>{{ $message }}</strong>
                                </span>
                            @enderror
                        </div>
                    </div>

                    <div class="form-group row">
                        <label for="street_number"
                            class="col-md-4 col-form-label text-md-right">{{ __('Número') }}</label>

                        <div class="col-md-8">
                            <input id="street_number" type="text"
                                class="form-control @error('street_number') is-invalid @enderror"
                                name="street_number" value="{{ old('street_number', $address->street_number) }}"
                                autocomplete="street_number" maxlength="100">

                            @error('street_number')
                                <span class="invalid-feedback" role="alert">
                                    <strong>{{ $message }}</strong>
                                </span>
                            @enderror
                        </div>
                    </div>

                    <div class="form-group row">
                        <label for="zip"
                            class="col-md-4 col-form-label text-md-right">{{ __('Código postal') }}</label>

                        <div class="col-md-4">
                            <input id="zip" type="text"
                                class="form-control @error('zip') is-invalid @enderror" name="zip"
                                value="{{ old('zip', $address->zip) }}" autocomplete="zip" maxlength="100">

                            @error('zip')
                                <span class="invalid-feedback" role="alert">
                                    <strong>{{ $message }}</strong>
                                </span>
                            @enderror
                        </div>
                    </div>

                    <div class="form-group row">
                        <label for="city"
                            class="col-md-4 col-form-label text-md-right">{{ __('Ciudad') }}</label>

                        <div class="col-md-8">
                            <input id="city" type="text"
                                class="form-control @error('city') is-invalid @enderror" name="city"
                                value="{{ old('city', $address->city) }}" autocomplete="city" maxlength="100">

                            @error('city')
                                <span class="invalid-feedback" role="alert">
                                    <strong>{{ $message }}</strong>
                                </span>
                            @enderror
                        </div>
                    </div>

                    <div class="form-group row">
                        <label for="state"
                            class="col-md-4 col-form-label text-md-right">{{ __('Provincia') }}</label>

                        <div class="col-md-8">
                            <select class="custom-select @error('state') is-invalid @enderror" name="state"
                                id="state">
                                <option value="" {{ old('state', $address->state) ? '' : 'selected' }} disabled>
                                    -- Selecciona provincia --</option>
                                            <optgroup label="España">
                                                <option {{ old('state', $address->state) === 'Álava' ? 'selected' : '' }}>Álava</option>
                                                <option {{ old('state', $address->state) === 'Albacete' ? 'selected' : '' }}>Albacete</option>
                                                <option {{ old('state', $address->state) === 'Alicante' ? 'selected' : '' }}>Alicante</option>
                                                <option {{ old('state', $address->state) === 'Almería' ? 'selected' : '' }}>Almería</option>
                                                <option {{ old('state', $address->state) === 'Asturias' ? 'selected' : '' }}>Asturias</option>
                                                <option {{ old('state', $address->state) === 'Ávila' ? 'selected' : '' }}>Ávila</option>
                                                <option {{ old('state', $address->state) === 'Badajoz' ? 'selected' : '' }}>Badajoz</option>
                                                <option {{ old('state', $address->state) === 'Baleares, Islas' ? 'selected' : '' }}>Baleares,
                                                    Islas
                                                </option>
                                                <option {{ old('state', $address->state) === 'Barcelona' ? 'selected' : '' }}>Barcelona
                                                </option>
                                                <option {{ old('state', $address->state) === 'Burgos' ? 'selected' : '' }}>Burgos</option>
                                                <option {{ old('state', $address->state) === 'Cáceres' ? 'selected' : '' }}>Cáceres</option>
                                                <option {{ old('state', $address->state) === 'Cádiz' ? 'selected' : '' }}>Cádiz</option>
                                                <option {{ old('state', $address->state) === 'Cantabria' ? 'selected' : '' }}>Cantabria
                                                </option>
                                                <option {{ old('state', $address->state) === 'Castellón' ? 'selected' : '' }}>Castellón
                                                </option>
                                                <option {{ old('state', $address->state) === 'Ceuta' ? 'selected' : '' }}>Ceuta</option>
                                                <option {{ old('state', $address->state) === 'Ciudad Real' ? 'selected' : '' }}>Ciudad Real
                                                </option>
                                                <option {{ old('state', $address->state) === 'Córdoba' ? 'selected' : '' }}>Córdoba</option>
                                                <option {{ old('state', $address->state) === 'Coruña, A' ? 'selected' : '' }}>Coruña, A
                                                </option>
                                                <option {{ old('state', $address->state) === 'Cuenca' ? 'selected' : '' }}>Cuenca</option>
                                                <option {{ old('state', $address->state) === 'Girona' ? 'selected' : '' }}>Girona</option>
                                                <option {{ old('state', $address->state) === 'Granada' ? 'selected' : '' }}>Granada</option>
                                                <option {{ old('state', $address->state) === 'Guadalajara' ? 'selected' : '' }}>Guadalajara
                                                </option>
                                                <option {{ old('state', $address->state) === 'Guipúzcoa' ? 'selected' : '' }}>Guipúzcoa
                                                </option>
                                                <option {{ old('state', $address->state) === 'Huelva' ? 'selected' : '' }}>Huelva</option>
                                                <option {{ old('state', $address->state) === 'Huesca' ? 'selected' : '' }}>Huesca</option>
                                                <option {{ old('state', $address->state) === 'Jaén' ? 'selected' : '' }}>Jaén</option>
                                                <option {{ old('state', $address->state) === 'León' ? 'selected' : '' }}>León</option>
                                                <option {{ old('state', $address->state) === 'Lleida' ? 'selected' : '' }}>Lleida</option>
                                                <option {{ old('state', $address->state) === 'Lugo' ? 'selected' : '' }}>Lugo</option>
                                                <option {{ old('state', $address->state) === 'Madrid' ? 'selected' : '' }}>Madrid</option>
                                                <option {{ old('state', $address->state) === 'Málaga' ? 'selected' : '' }}>Málaga</option>
                                                <option {{ old('state', $address->state) === 'Melilla' ? 'selected' : '' }}>Melilla</option>
                                                <option {{ old('state', $address->state) === 'Murcia' ? 'selected' : '' }}>Murcia</option>
                                                <option {{ old('state', $address->state) === 'Navarra' ? 'selected' : '' }}>Navarra</option>
                                                <option {{ old('state', $address->state) === 'Ourense' ? 'selected' : '' }}>Ourense</option>
                                                <option {{ old('state', $address->state) === 'Palencia' ? 'selected' : '' }}>Palencia</option>
                                                <option {{ old('state', $address->state) === 'Palmas, Las' ? 'selected' : '' }}>Palmas, Las
                                                </option>
                                                <option {{ old('state', $address->state) === 'Pontevedra' ? 'selected' : '' }}>Pontevedra
                                                </option>
                                                <option {{ old('state', $address->state) === 'Rioja, La' ? 'selected' : '' }}>Rioja, La
                                                </option>
                                                <option {{ old('state', $address->state) === 'Salamanca' ? 'selected' : '' }}>Salamanca
                                                </option>
                                                <option {{ old('state', $address->state) === 'Santa Cruz de Tenerife' ? 'selected' : '' }}>
                                                    Santa
                                                    Cruz de Tenerife</option>
                                                <option {{ old('state', $address->state) === 'Segovia' ? 'selected' : '' }}>Segovia</option>
                                                <option {{ old('state', $address->state) === 'Sevilla' ? 'selected' : '' }}>Sevilla</option>
                                                <option {{ old('state', $address->state) === 'Soria' ? 'selected' : '' }}>Soria</option>
                                                <option {{ old('state', $address->state) === 'Tarragona' ? 'selected' : '' }}>Tarragona
                                                </option>
                                                <option {{ old('state', $address->state) === 'Teruel' ? 'selected' : '' }}>Teruel</option>
                                                <option {{ old('state', $address->state) === 'Toledo' ? 'selected' : '' }}>Toledo</option>
                                                <option {{ old('state', $address->state) === 'Valencia' ? 'selected' : '' }}>Valencia</option>
                                                <option {{ old('state', $address->state) === 'Valladolid' ? 'selected' : '' }}>Valladolid
                                                </option>
                                                <option {{ old('state', $address->state) === 'Vizcaya' ? 'selected' : '' }}>Vizcaya</option>
                                                <option {{ old('state', $address->state) === 'Zamora' ? 'selected' : '' }}>Zamora</option>
                                                <option {{ old('state', $address->state) === 'Zaragoza' ? 'selected' : '' }}>Zaragoza</option>
                                            </optgroup>
                            </select>

                            @error('state')
                                <span class="invalid-feedback" role="alert">
                                    <strong>{{ $message }}</strong>
                                </span>
                            @enderror
                        </div>
                    </div>

                    <div class="form-group row">
                        <label for="country"
                            class="col-md-4 col-form-label text-md-right">{{ __('Pais') }}</label>

                        <div class="col-md-8">
                            <select class="custom-select @error('country') is-invalid @enderror"
                                id="country" name="country">
                                            <option value="AF" {{ old('country', $address->country) === 'AF' ? 'selected' : '' }}>
                                                Afganistán</option>
                                            <option value="AL" {{ old('country', $address->country) === 'AL' ? 'selected' : '' }}>Albania
                                            </option>
                                            <option value="DE" {{ old('country', $address->country) === 'DE' ? 'selected' : '' }}>Alemania
                                            </option>
                                            <option value="AD" {{ old('country', $address->country) === 'AD' ? 'selected' : '' }}>Andorra
                                            </option>
                                            <option value="AO" {{ old('country', $address->country) === 'AO' ? 'selected' : '' }}>Angola
                                            </option>
                                            <option value="AI" {{ old('country', $address->country) === 'AI' ? 'selected' : '' }}>Anguila
                                            </option>
                                            <option value="AQ" {{ old('country', $address->country) === 'AQ' ? 'selected' : '' }}>
                                                Antártida</option>
                                            <option value="AG" {{ old('country', $address->country) === 'AG' ? 'selected' : '' }}>Antigua
                                                y Barbuda
                                            </option>
                                            <option value="AN" {{ old('country', $address->country) === 'AN' ? 'selected' : '' }}>Antillas
                                                holandesas
                                            </option>
                                            <option value="SA" {{ old('country', $address->country) === 'SA' ? 'selected' : '' }}>Arabia
                                                Saudí
                                            </option>
                                            <option value="DZ" {{ old('country', $address->country) === 'DZ' ? 'selected' : '' }}>Argelia
                                            </option>
                                            <option value="AR" {{ old('country', $address->country) === 'AR' ? 'selected' : '' }}>
                                                Argentina</option>
                                            <option value="AM" {{ old('country', $address->country) === 'AM' ? 'selected' : '' }}>Armenia
                                            </option>
                                            <option value="AW" {{ old('country', $address->country) === 'AW' ? 'selected' : '' }}>Aruba
                                            </option>
                                            <option value="AU" {{ old('country', $address->country) === 'AU' ? 'selected' : '' }}>
                                                Australia</option>
                                            <option value="AT" {{ old('country', $address->country) === 'AT' ? 'selected' : '' }}>Austria
                                            </option>
                                            <option value="AZ" {{ old('country', $address->country) === 'AZ' ? 'selected' : '' }}>
                                                Azerbaiyán</option>
                                            <option value="BS" {{ old('country', $address->country) === 'BS' ? 'selected' : '' }}>Bahamas
                                            </option>
                                            <option value="BH" {{ old('country', $address->country) === 'BH' ? 'selected' : '' }}>Bahrein
                                            </option>
                                            <option value="BD" {{ old('country', $address->country) === 'BD' ? 'selected' : '' }}>
                                                Bangladesh</option>
                                            <option value="BB" {{ old('country', $address->country) === 'BB' ? 'selected' : '' }}>Barbados
                                            </option>
                                            <option value="BE" {{ old('country', $address->country) === 'BE' ? 'selected' : '' }}>Bélgica
                                            </option>
                                            <option value="BZ" {{ old('country', $address->country) === 'BZ' ? 'selected' : '' }}>Belice
                                            </option>
                                            <option value="BJ" {{ old('country', $address->country) === 'BJ' ? 'selected' : '' }}>Benín
                                            </option>
                                            <option value="BM" {{ old('country', $address->country) === 'BM' ? 'selected' : '' }}>Bermudas
                                            </option>
                                            <option value="BT" {{ old('country', $address->country) === 'BT' ? 'selected' : '' }}>Bhután
                                            </option>
                                            <option value="BY" {{ old('country', $address->country) === 'BY' ? 'selected' : '' }}>
                                                Bielorrusia
                                            </option>
                                            <option value="MM" {{ old('country', $address->country) === 'MM' ? 'selected' : '' }}>Birmania
                                            </option>
                                            <option value="BO" {{ old('country', $address->country) === 'BO' ? 'selected' : '' }}>Bolivia
                                            </option>
                                            <option value="BA" {{ old('country', $address->country) === 'BA' ? 'selected' : '' }}>Bosnia y
                                                Herzegovina</option>
                                            <option value="BW" {{ old('country', $address->country) === 'BW' ? 'selected' : '' }}>Botsuana
                                            </option>
                                            <option value="BR" {{ old('country', $address->country) === 'BR' ? 'selected' : '' }}>Brasil
                                            </option>
                                            <option value="BN" {{ old('country', $address->country) === 'BN' ? 'selected' : '' }}>Brunei
                                            </option>
                                            <option value="BG" {{ old('country', $address->country) === 'BG' ? 'selected' : '' }}>Bulgaria
                                            </option>
                                            <option value="BF" {{ old('country', $address->country) === 'BF' ? 'selected' : '' }}>Burkina
                                                Faso
                                            </option>
                                            <option value="BI" {{ old('country', $address->country) === 'BI' ? 'selected' : '' }}>Burundi
                                            </option>
                                            <option value="CV" {{ old('country', $address->country) === 'CV' ? 'selected' : '' }}>Cabo
                                                Verde</option>
                                            <option value="KH" {{ old('country', $address->country) === 'KH' ? 'selected' : '' }}>Camboya
                                            </option>
                                            <option value="CM" {{ old('country', $address->country) === 'CM' ? 'selected' : '' }}>Camerún
                                            </option>
                                            <option value="CA" {{ old('country', $address->country) === 'CA' ? 'selected' : '' }}>Canadá
                                            </option>
                                            <option value="TD" {{ old('country', $address->country) === 'TD' ? 'selected' : '' }}>Chad
                                            </option>
                                            <option value="CL" {{ old('country', $address->country) === 'CL' ? 'selected' : '' }}>Chile
                                            </option>
                                            <option value="CN" {{ old('country', $address->country) === 'CN' ? 'selected' : '' }}>China
                                            </option>
                                            <option value="CY" {{ old('country', $address->country) === 'CY' ? 'selected' : '' }}>Chipre
                                            </option>
                                            <option value="VA" {{ old('country', $address->country) === 'VA' ? 'selected' : '' }}>Ciudad
                                                estado del
                                                Vaticano</option>
                                            <option value="CO" {{ old('country', $address->country) === 'CO' ? 'selected' : '' }}>Colombia
                                            </option>
                                            <option value="KM" {{ old('country', $address->country) === 'KM' ? 'selected' : '' }}>Comores
                                            </option>
                                            <option value="CG" {{ old('country', $address->country) === 'CG' ? 'selected' : '' }}>Congo
                                            </option>
                                            <option value="KR" {{ old('country', $address->country) === 'KR' ? 'selected' : '' }}>Corea
                                            </option>
                                            <option value="KP" {{ old('country', $address->country) === 'KP' ? 'selected' : '' }}>Corea
                                                del Norte
                                            </option>
                                            <option value="CI" {{ old('country', $address->country) === 'CI' ? 'selected' : '' }}>Costa
                                                del Marfíl
                                            </option>
                                            <option value="CR" {{ old('country', $address->country) === 'CR' ? 'selected' : '' }}>Costa
                                                Rica</option>
                                            <option value="HR" {{ old('country', $address->country) === 'HR' ? 'selected' : '' }}>Croacia
                                            </option>
                                            <option value="CU" {{ old('country', $address->country) === 'CU' ? 'selected' : '' }}>Cuba
                                            </option>
                                            <option value="DK" {{ old('country', $address->country) === 'DK' ? 'selected' : '' }}>
                                                Dinamarca</option>
                                            <option value="DJ" {{ old('country', $address->country) === 'DJ' ? 'selected' : '' }}>Djibouri
                                            </option>
                                            <option value="DM" {{ old('country', $address->country) === 'DM' ? 'selected' : '' }}>Dominica
                                            </option>
                                            <option value="EC" {{ old('country', $address->country) === 'EC' ? 'selected' : '' }}>Ecuador
                                            </option>
                                            <option value="EG" {{ old('country', $address->country) === 'EG' ? 'selected' : '' }}>Egipto
                                            </option>
                                            <option value="SV" {{ old('country', $address->country) === 'SV' ? 'selected' : '' }}>El
                                                Salvador
                                            </option>
                                            <option value="AE" {{ old('country', $address->country) === 'AE' ? 'selected' : '' }}>Emiratos
                                                Arabes
                                                Unidos</option>
                                            <option value="ER" {{ old('country', $address->country) === 'ER' ? 'selected' : '' }}>Eritrea
                                            </option>
                                            <option value="SK" {{ old('country', $address->country) === 'SK' ? 'selected' : '' }}>
                                                Eslovaquia</option>
                                            <option value="SI" {{ old('country', $address->country) === 'SI' ? 'selected' : '' }}>
                                                Eslovenia</option>
                                            <option value="ES"
                                                {{ old('country', $address->country) === 'ES' ? 'selected' : (!old('country', $address->country) ? 'selected' : '') }}>
                                                España</option>
                                            <option value="US" {{ old('country', $address->country) === 'US' ? 'selected' : '' }}>Estados
                                                Unidos
                                            </option>
                                            <option value="EE" {{ old('country', $address->country) === 'EE' ? 'selected' : '' }}>Estonia
                                            </option>
                                            <option value="ET" {{ old('country', $address->country) === 'ET' ? 'selected' : '' }}>Etiopía
                                            </option>
                                            <option value="MK" {{ old('country', $address->country) === 'MK' ? 'selected' : '' }}>
                                                Ex-República
                                                Yugoslava de Macedonia</option>
                                            <option value="PH" {{ old('country', $address->country) === 'PH' ? 'selected' : '' }}>
                                                Filipinas</option>
                                            <option value="FI" {{ old('country', $address->country) === 'FI' ? 'selected' : '' }}>
                                                Finlandia</option>
                                            <option value="FR" {{ old('country', $address->country) === 'FR' ? 'selected' : '' }}>Francia
                                            </option>
                                            <option value="GA" {{ old('country', $address->country) === 'GA' ? 'selected' : '' }}>Gabón
                                            </option>
                                            <option value="GM" {{ old('country', $address->country) === 'GM' ? 'selected' : '' }}>Gambia
                                            </option>
                                            <option value="GE" {{ old('country', $address->country) === 'GE' ? 'selected' : '' }}>Georgia
                                            </option>
                                            <option value="GS" {{ old('country', $address->country) === 'GS' ? 'selected' : '' }}>Georgia
                                                del Sur y
                                                las islas Sandwich del Sur</option>
                                            <option value="GH" {{ old('country', $address->country) === 'GH' ? 'selected' : '' }}>Ghana
                                            </option>
                                            <option value="GI" {{ old('country', $address->country) === 'GI' ? 'selected' : '' }}>
                                                Gibraltar</option>
                                            <option value="GD" {{ old('country', $address->country) === 'GD' ? 'selected' : '' }}>Granada
                                            </option>
                                            <option value="GR" {{ old('country', $address->country) === 'GR' ? 'selected' : '' }}>Grecia
                                            </option>
                                            <option value="GL" {{ old('country', $address->country) === 'GL' ? 'selected' : '' }}>
                                                Groenlandia
                                            </option>
                                            <option value="GP" {{ old('country', $address->country) === 'GP' ? 'selected' : '' }}>
                                                Guadalupe</option>
                                            <option value="GU" {{ old('country', $address->country) === 'GU' ? 'selected' : '' }}>Guam
                                            </option>
                                            <option value="GT" {{ old('country', $address->country) === 'GT' ? 'selected' : '' }}>
                                                Guatemala</option>
                                            <option value="GY" {{ old('country', $address->country) === 'GY' ? 'selected' : '' }}>Guayana
                                            </option>
                                            <option value="GF" {{ old('country', $address->country) === 'GF' ? 'selected' : '' }}>Guayana
                                                francesa
                                            </option>
                                            <option value="GN" {{ old('country', $address->country) === 'GN' ? 'selected' : '' }}>Guinea
                                            </option>
                                            <option value="GQ" {{ old('country', $address->country) === 'GQ' ? 'selected' : '' }}>Guinea
                                                Ecuatorial
                                            </option>
                                            <option value="GW" {{ old('country', $address->country) === 'GW' ? 'selected' : '' }}>
                                                Guinea-Bissau
                                            </option>
                                            <option value="HT" {{ old('country', $address->country) === 'HT' ? 'selected' : '' }}>Haití
                                            </option>
                                            <option value="NL" {{ old('country', $address->country) === 'NL' ? 'selected' : '' }}>Holanda
                                            </option>
                                            <option value="HN" {{ old('country', $address->country) === 'HN' ? 'selected' : '' }}>Honduras
                                            </option>
                                            <option value="HK" {{ old('country', $address->country) === 'HK' ? 'selected' : '' }}>Hong
                                                Kong R. A. E
                                            </option>
                                            <option value="HU" {{ old('country', $address->country) === 'HU' ? 'selected' : '' }}>Hungría
                                            </option>
                                            <option value="IN" {{ old('country', $address->country) === 'IN' ? 'selected' : '' }}>India
                                            </option>
                                            <option value="ID" {{ old('country', $address->country) === 'ID' ? 'selected' : '' }}>
                                                Indonesia</option>
                                            <option value="IQ" {{ old('country', $address->country) === 'IQ' ? 'selected' : '' }}>Irak
                                            </option>
                                            <option value="IR" {{ old('country', $address->country) === 'IR' ? 'selected' : '' }}>Irán
                                            </option>
                                            <option value="IE" {{ old('country', $address->country) === 'IE' ? 'selected' : '' }}>Irlanda
                                            </option>
                                            <option value="BV" {{ old('country', $address->country) === 'BV' ? 'selected' : '' }}>Isla
                                                Bouvet
                                            </option>
                                            <option value="CX" {{ old('country', $address->country) === 'CX' ? 'selected' : '' }}>Isla
                                                Christmas
                                            </option>
                                            <option value="HM" {{ old('country', $address->country) === 'HM' ? 'selected' : '' }}>Isla
                                                Heard e Islas
                                                McDonald</option>
                                            <option value="IS" {{ old('country', $address->country) === 'IS' ? 'selected' : '' }}>Islandia
                                            </option>
                                            <option value="KY" {{ old('country', $address->country) === 'KY' ? 'selected' : '' }}>Islas
                                                Caimán
                                            </option>
                                            <option value="CK" {{ old('country', $address->country) === 'CK' ? 'selected' : '' }}>Islas
                                                Cook</option>
                                            <option value="CC" {{ old('country', $address->country) === 'CC' ? 'selected' : '' }}>Islas de
                                                Cocos o
                                                Keeling</option>
                                            <option value="FO" {{ old('country', $address->country) === 'FO' ? 'selected' : '' }}>Islas
                                                Faroe
                                            </option>
                                            <option value="FJ" {{ old('country', $address->country) === 'FJ' ? 'selected' : '' }}>Islas
                                                Fiyi</option>
                                            <option value="FK" {{ old('country', $address->country) === 'FK' ? 'selected' : '' }}>Islas
                                                Malvinas
                                                Islas Falkland</option>
                                            <option value="MP" {{ old('country', $address->country) === 'MP' ? 'selected' : '' }}>Islas
                                                Marianas del
                                                norte</option>
                                            <option value="MH" {{ old('country', $address->country) === 'MH' ? 'selected' : '' }}>Islas
                                                Marshall
                                            </option>
                                            <option value="UM" {{ old('country', $address->country) === 'UM' ? 'selected' : '' }}>Islas
                                                menores de
                                                Estados Unidos</option>
                                            <option value="PW" {{ old('country', $address->country) === 'PW' ? 'selected' : '' }}>Islas
                                                Palau
                                            </option>
                                            <option value="SB" {{ old('country', $address->country) === 'SB' ? 'selected' : '' }}>Islas
                                                Salomón
                                            </option>
                                            <option value="TK" {{ old('country', $address->country) === 'TK' ? 'selected' : '' }}>Islas
                                                Tokelau
                                            </option>
                                            <option value="TC" {{ old('country', $address->country) === 'TC' ? 'selected' : '' }}>Islas
                                                Turks y
                                                Caicos</option>
                                            <option value="VI" {{ old('country', $address->country) === 'VI' ? 'selected' : '' }}>Islas
                                                Vírgenes
                                                EE.UU.</option>
                                            <option value="VG" {{ old('country', $address->country) === 'VG' ? 'selected' : '' }}>Islas
                                                Vírgenes
                                                Reino Unido</option>
                                            <option value="IL" {{ old('country', $address->country) === 'IL' ? 'selected' : '' }}>Israel
                                            </option>
                                            <option value="IT" {{ old('country', $address->country) === 'IT' ? 'selected' : '' }}>Italia
                                            </option>
                                            <option value="JM" {{ old('country', $address->country) === 'JM' ? 'selected' : '' }}>Jamaica
                                            </option>
                                            <option value="JP" {{ old('country', $address->country) === 'JP' ? 'selected' : '' }}>Japón
                                            </option>
                                            <option value="JO" {{ old('country', $address->country) === 'JO' ? 'selected' : '' }}>Jordania
                                            </option>
                                            <option value="KZ" {{ old('country', $address->country) === 'KZ' ? 'selected' : '' }}>
                                                Kazajistán</option>
                                            <option value="KE" {{ old('country', $address->country) === 'KE' ? 'selected' : '' }}>Kenia
                                            </option>
                                            <option value="KG" {{ old('country', $address->country) === 'KG' ? 'selected' : '' }}>
                                                Kirguizistán
                                            </option>
                                            <option value="KI" {{ old('country', $address->country) === 'KI' ? 'selected' : '' }}>Kiribati
                                            </option>
                                            <option value="KW" {{ old('country', $address->country) === 'KW' ? 'selected' : '' }}>Kuwait
                                            </option>
                                            <option value="LA" {{ old('country', $address->country) === 'LA' ? 'selected' : '' }}>Laos
                                            </option>
                                            <option value="LS" {{ old('country', $address->country) === 'LS' ? 'selected' : '' }}>Lesoto
                                            </option>
                                            <option value="LV" {{ old('country', $address->country) === 'LV' ? 'selected' : '' }}>Letonia
                                            </option>
                                            <option value="LB" {{ old('country', $address->country) === 'LB' ? 'selected' : '' }}>Líbano
                                            </option>
                                            <option value="LR" {{ old('country', $address->country) === 'LR' ? 'selected' : '' }}>Liberia
                                            </option>
                                            <option value="LY" {{ old('country', $address->country) === 'LY' ? 'selected' : '' }}>Libia
                                            </option>
                                            <option value="LI" {{ old('country', $address->country) === 'LI' ? 'selected' : '' }}>
                                                Liechtenstein
                                            </option>
                                            <option value="LT" {{ old('country', $address->country) === 'LT' ? 'selected' : '' }}>Lituania
                                            </option>
                                            <option value="LU" {{ old('country', $address->country) === 'LU' ? 'selected' : '' }}>
                                                Luxemburgo</option>
                                            <option value="MO" {{ old('country', $address->country) === 'MO' ? 'selected' : '' }}>Macao R.
                                                A. E
                                            </option>
                                            <option value="MG" {{ old('country', $address->country) === 'MG' ? 'selected' : '' }}>
                                                Madagascar</option>
                                            <option value="MY" {{ old('country', $address->country) === 'MY' ? 'selected' : '' }}>Malasia
                                            </option>
                                            <option value="MW" {{ old('country', $address->country) === 'MW' ? 'selected' : '' }}>Malawi
                                            </option>
                                            <option value="MV" {{ old('country', $address->country) === 'MV' ? 'selected' : '' }}>Maldivas
                                            </option>
                                            <option value="ML" {{ old('country', $address->country) === 'ML' ? 'selected' : '' }}>Malí
                                            </option>
                                            <option value="MT" {{ old('country', $address->country) === 'MT' ? 'selected' : '' }}>Malta
                                            </option>
                                            <option value="MA" {{ old('country', $address->country) === 'MA' ? 'selected' : '' }}>
                                                Marruecos</option>
                                            <option value="MQ" {{ old('country', $address->country) === 'MQ' ? 'selected' : '' }}>
                                                Martinica</option>
                                            <option value="MU" {{ old('country', $address->country) === 'MU' ? 'selected' : '' }}>Mauricio
                                            </option>
                                            <option value="MR" {{ old('country', $address->country) === 'MR' ? 'selected' : '' }}>
                                                Mauritania</option>
                                            <option value="YT" {{ old('country', $address->country) === 'YT' ? 'selected' : '' }}>Mayotte
                                            </option>
                                            <option value="MX" {{ old('country', $address->country) === 'MX' ? 'selected' : '' }}>México
                                            </option>
                                            <option value="FM" {{ old('country', $address->country) === 'FM' ? 'selected' : '' }}>
                                                Micronesia</option>
                                            <option value="MD" {{ old('country', $address->country) === 'MD' ? 'selected' : '' }}>Moldavia
                                            </option>
                                            <option value="MC" {{ old('country', $address->country) === 'MC' ? 'selected' : '' }}>Mónaco
                                            </option>
                                            <option value="MN" {{ old('country', $address->country) === 'MN' ? 'selected' : '' }}>Mongolia
                                            </option>
                                            <option value="MS" {{ old('country', $address->country) === 'MS' ? 'selected' : '' }}>
                                                Montserrat</option>
                                            <option value="MZ" {{ old('country', $address->country) === 'MZ' ? 'selected' : '' }}>
                                                Mozambique</option>
                                            <option value="NA" {{ old('country', $address->country) === 'NA' ? 'selected' : '' }}>Namibia
                                            </option>
                                            <option value="NR" {{ old('country', $address->country) === 'NR' ? 'selected' : '' }}>Nauru
                                            </option>
                                            <option value="NP" {{ old('country', $address->country) === 'NP' ? 'selected' : '' }}>Nepal
                                            </option>
                                            <option value="NI" {{ old('country', $address->country) === 'NI' ? 'selected' : '' }}>
                                                Nicaragua</option>
                                            <option value="NE" {{ old('country', $address->country) === 'NE' ? 'selected' : '' }}>Níger
                                            </option>
                                            <option value="NG" {{ old('country', $address->country) === 'NG' ? 'selected' : '' }}>Nigeria
                                            </option>
                                            <option value="NU" {{ old('country', $address->country) === 'NU' ? 'selected' : '' }}>Niue
                                            </option>
                                            <option value="NF" {{ old('country', $address->country) === 'NF' ? 'selected' : '' }}>Norfolk
                                            </option>
                                            <option value="NO" {{ old('country', $address->country) === 'NO' ? 'selected' : '' }}>Noruega
                                            </option>
                                            <option value="NC" {{ old('country', $address->country) === 'NC' ? 'selected' : '' }}>Nueva
                                                Caledonia
                                            </option>
                                            <option value="NZ" {{ old('country', $address->country) === 'NZ' ? 'selected' : '' }}>Nueva
                                                Zelanda
                                            </option>
                                            <option value="OM" {{ old('country', $address->country) === 'OM' ? 'selected' : '' }}>Omán
                                            </option>
                                            <option value="PA" {{ old('country', $address->country) === 'PA' ? 'selected' : '' }}>Panamá
                                            </option>
                                            <option value="PG" {{ old('country', $address->country) === 'PG' ? 'selected' : '' }}>Papua
                                                Nueva Guinea
                                            </option>
                                            <option value="PK" {{ old('country', $address->country) === 'PK' ? 'selected' : '' }}>
                                                Paquistán</option>
                                            <option value="PY" {{ old('country', $address->country) === 'PY' ? 'selected' : '' }}>Paraguay
                                            </option>
                                            <option value="PE" {{ old('country', $address->country) === 'PE' ? 'selected' : '' }}>Perú
                                            </option>
                                            <option value="PN" {{ old('country', $address->country) === 'PN' ? 'selected' : '' }}>Pitcairn
                                            </option>
                                            <option value="PF" {{ old('country', $address->country) === 'PF' ? 'selected' : '' }}>
                                                Polinesia francesa
                                            </option>
                                            <option value="PL" {{ old('country', $address->country) === 'PL' ? 'selected' : '' }}>Polonia
                                            </option>
                                            <option value="PT" {{ old('country', $address->country) === 'PT' ? 'selected' : '' }}>Portugal
                                            </option>
                                            <option value="PR" {{ old('country', $address->country) === 'PR' ? 'selected' : '' }}>Puerto
                                                Rico
                                            </option>
                                            <option value="QA" {{ old('country', $address->country) === 'QA' ? 'selected' : '' }}>Qatar
                                            </option>
                                            <option value="GB" {{ old('country', $address->country) === 'GB' ? 'selected' : '' }}>Reino
                                                Unido
                                            </option>
                                            <option value="CF" {{ old('country', $address->country) === 'CF' ? 'selected' : '' }}>
                                                República
                                                Centroafricana</option>
                                            <option value="CZ" {{ old('country', $address->country) === 'CZ' ? 'selected' : '' }}>
                                                República Checa
                                            </option>
                                            <option value="ZA" {{ old('country', $address->country) === 'ZA' ? 'selected' : '' }}>
                                                República de
                                                Sudáfrica</option>
                                            <option value="CD" {{ old('country', $address->country) === 'CD' ? 'selected' : '' }}>
                                                República
                                                Democrática del Congo Zaire</option>
                                            <option value="DO" {{ old('country', $address->country) === 'DO' ? 'selected' : '' }}>
                                                República
                                                Dominicana</option>
                                            <option value="RE" {{ old('country', $address->country) === 'RE' ? 'selected' : '' }}>Reunión
                                            </option>
                                            <option value="RW" {{ old('country', $address->country) === 'RW' ? 'selected' : '' }}>Ruanda
                                            </option>
                                            <option value="RO" {{ old('country', $address->country) === 'RO' ? 'selected' : '' }}>Rumania
                                            </option>
                                            <option value="RU" {{ old('country', $address->country) === 'RU' ? 'selected' : '' }}>Rusia
                                            </option>
                                            <option value="WS" {{ old('country', $address->country) === 'WS' ? 'selected' : '' }}>Samoa
                                            </option>
                                            <option value="AS" {{ old('country', $address->country) === 'AS' ? 'selected' : '' }}>Samoa
                                                occidental
                                            </option>
                                            <option value="KN" {{ old('country', $address->country) === 'KN' ? 'selected' : '' }}>San
                                                Kitts y Nevis
                                            </option>
                                            <option value="SM" {{ old('country', $address->country) === 'SM' ? 'selected' : '' }}>San
                                                Marino</option>
                                            <option value="PM" {{ old('country', $address->country) === 'PM' ? 'selected' : '' }}>San
                                                Pierre y
                                                Miquelon</option>
                                            <option value="VC" {{ old('country', $address->country) === 'VC' ? 'selected' : '' }}>San
                                                Vicente e Islas
                                                Granadinas</option>
                                            <option value="SH" {{ old('country', $address->country) === 'SH' ? 'selected' : '' }}>Santa
                                                Helena
                                            </option>
                                            <option value="LC" {{ old('country', $address->country) === 'LC' ? 'selected' : '' }}>Santa
                                                Lucía
                                            </option>
                                            <option value="ST" {{ old('country', $address->country) === 'ST' ? 'selected' : '' }}>Santo
                                                Tomé y
                                                Príncipe</option>
                                            <option value="SN" {{ old('country', $address->country) === 'SN' ? 'selected' : '' }}>Senegal
                                            </option>
                                            <option value="YU" {{ old('country', $address->country) === 'YU' ? 'selected' : '' }}>Serbia y
                                                Montenegro
                                            </option>
                                            <option value="SC" {{ old('country', $address->country) === 'SC' ? 'selected' : '' }}>
                                                Seychelles</option>
                                            <option value="SL" {{ old('country', $address->country) === 'SL' ? 'selected' : '' }}>Sierra
                                                Leona
                                            </option>
                                            <option value="SG" {{ old('country', $address->country) === 'SG' ? 'selected' : '' }}>Singapur
                                            </option>
                                            <option value="SY" {{ old('country', $address->country) === 'SY' ? 'selected' : '' }}>Siria
                                            </option>
                                            <option value="SO" {{ old('country', $address->country) === 'SO' ? 'selected' : '' }}>Somalia
                                            </option>
                                            <option value="LK" {{ old('country', $address->country) === 'LK' ? 'selected' : '' }}>Sri
                                                Lanka</option>
                                            <option value="SZ" {{ old('country', $address->country) === 'SZ' ? 'selected' : '' }}>
                                                Suazilandia
                                            </option>
                                            <option value="SD" {{ old('country', $address->country) === 'SD' ? 'selected' : '' }}>Sudán
                                            </option>
                                            <option value="SE" {{ old('country', $address->country) === 'SE' ? 'selected' : '' }}>Suecia
                                            </option>
                                            <option value="CH" {{ old('country', $address->country) === 'CH' ? 'selected' : '' }}>Suiza
                                            </option>
                                            <option value="SR" {{ old('country', $address->country) === 'SR' ? 'selected' : '' }}>Surinam
                                            </option>
                                            <option value="SJ" {{ old('country', $address->country) === 'SJ' ? 'selected' : '' }}>Svalbard
                                            </option>
                                            <option value="TH" {{ old('country', $address->country) === 'TH' ? 'selected' : '' }}>
                                                Tailandia</option>
                                            <option value="TW" {{ old('country', $address->country) === 'TW' ? 'selected' : '' }}>Taiwán
                                            </option>
                                            <option value="TZ" {{ old('country', $address->country) === 'TZ' ? 'selected' : '' }}>Tanzania
                                            </option>
                                            <option value="TJ" {{ old('country', $address->country) === 'TJ' ? 'selected' : '' }}>
                                                Tayikistán</option>
                                            <option value="IO" {{ old('country', $address->country) === 'IO' ? 'selected' : '' }}>
                                                Territorios
                                                británicos del océano Indico</option>
                                            <option value="TF" {{ old('country', $address->country) === 'TF' ? 'selected' : '' }}>
                                                Territorios
                                                franceses del sur</option>
                                            <option value="TP" {{ old('country', $address->country) === 'TP' ? 'selected' : '' }}>Timor
                                                Oriental
                                            </option>
                                            <option value="TG" {{ old('country', $address->country) === 'TG' ? 'selected' : '' }}>Togo
                                            </option>
                                            <option value="TO" {{ old('country', $address->country) === 'TO' ? 'selected' : '' }}>Tonga
                                            </option>
                                            <option value="TT" {{ old('country', $address->country) === 'TT' ? 'selected' : '' }}>Trinidad
                                                y Tobago
                                            </option>
                                            <option value="TN" {{ old('country', $address->country) === 'TN' ? 'selected' : '' }}>Túnez
                                            </option>
                                            <option value="TM" {{ old('country', $address->country) === 'TM' ? 'selected' : '' }}>
                                                Turkmenistán
                                            </option>
                                            <option value="TR" {{ old('country', $address->country) === 'TR' ? 'selected' : '' }}>Turquía
                                            </option>
                                            <option value="TV" {{ old('country', $address->country) === 'TV' ? 'selected' : '' }}>Tuvalu
                                            </option>
                                            <option value="UA" {{ old('country', $address->country) === 'UA' ? 'selected' : '' }}>Ucrania
                                            </option>
                                            <option value="UG" {{ old('country', $address->country) === 'UG' ? 'selected' : '' }}>Uganda
                                            </option>
                                            <option value="UY" {{ old('country', $address->country) === 'UY' ? 'selected' : '' }}>Uruguay
                                            </option>
                                            <option value="UZ" {{ old('country', $address->country) === 'UZ' ? 'selected' : '' }}>
                                                Uzbekistán</option>
                                            <option value="VU" {{ old('country', $address->country) === 'VU' ? 'selected' : '' }}>Vanuatu
                                            </option>
                                            <option value="VE" {{ old('country', $address->country) === 'VE' ? 'selected' : '' }}>
                                                Venezuela</option>
                                            <option value="VN" {{ old('country', $address->country) === 'VN' ? 'selected' : '' }}>Vietnam
                                            </option>
                                            <option value="WF" {{ old('country', $address->country) === 'WF' ? 'selected' : '' }}>Wallis y
                                                Futuna
                                            </option>
                                            <option value="YE" {{ old('country', $address->country) === 'YE' ? 'selected' : '' }}>Yemen
                                            </option>
                                            <option value="ZM" {{ old('country', $address->country) === 'ZM' ? 'selected' : '' }}>Zambia
                                            </option>
                                            <option value="ZW" {{ old('country', $address->country) === 'ZW' ? 'selected' : '' }}>Zimbabue
                                            </option>
                            </select>

                            @error('country')
                                <span class="invalid-feedback" role="alert">
                                    <strong>{{ $message }}</strong>
                                </span>
                            @enderror
                        </div>
                    </div>

                    <div class="form-group row">
                        <div class="col-sm-8 offset-sm-4">
                            <a class="btn btn-secondary btn-block mb-3 text-center" role="button"
                                data-toggle="collapse" href="#publicCompanyFields" aria-expanded="false"
                                aria-controls="publicCompanyFields"><i class="ion-md-android-clipboard"></i>
                                Pertenece a Empresa Pública</a>
                            <div class="collapse" id="publicCompanyFields">
                                <label for="ofcont" class="control-label">Oficina Contable</label>
                                <input class="form-control mb-3" id="ofcont"
                                    title="Introduzca la oficina contable" name="ofcont" type="text"
                                    value="{{ old('ofcont', $address->ofcont) }}">

                                @error('ofcont')
                                    <span class="invalid-feedback" role="alert">
                                        <strong>{{ $message }}</strong>
                                    </span>
                                @enderror

                                <label for="gestor" class="control-label">Órgano Gestor</label>
                                <input class="form-control mb-3" id="gestor"
                                    title="Introduzca el órgano gestor" name="gestor" type="text"
                                    value="{{ old('gestor', $address->gestor) }}">

                                @error('gestor')
                                    <span class="invalid-feedback" role="alert">
                                        <strong>{{ $message }}</strong>
                                    </span>
                                @enderror

                                <label for="untram" class="control-label">Unidad Tramitadora</label>
                                <input class="form-control mb-3" id="untram"
                                    title="Introduzca la Unidad Tramitadora" name="untram" type="text"
                                    value="{{ old('untram', $address->untram) }}">

                                @error('untram')
                                    <span class="invalid-feedback" role="alert">
                                        <strong>{{ $message }}</strong>
                                    </span>
                                @enderror
                            </div>
                        </div>
                    </div>

                    <div class="form-group row mb-0">
                        <div class="col-md-8 offset-md-4">
                            <button type="submit" class="btn btn-primary">
                                Guardar cambios
                            </button>
                            <a href="{{ route('invoices.index') }}" class="btn btn-secondary">Cancelar</a>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
