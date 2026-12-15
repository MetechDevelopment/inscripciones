<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"
    data-tenant="{{ \Spatie\Multitenancy\Models\Tenant::current()?->domain }}">

    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <!-- CSRF Token -->
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        <!-- Fonts -->
        <link rel="dns-prefetch" href="//fonts.gstatic.com">
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
        <link href="https://code.ionicframework.com/ionicons/2.0.1/css/ionicons.min.css" rel="stylesheet">
        <link href="https://cdn.lineicons.com/3.0/lineicons.css" rel="stylesheet">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @fluxAppearance

        @if (isset($checkout))
            @include('partials.' . $checkout->campaign->partner->client->slug . '.head')
        @endif
    </head>

    <body class="{{ $domain }} domain-{{ $domain }}">
        @if (isset($checkout))
            @include('partials.' . $checkout->campaign->partner->client->slug . '.body')
        @endif

        <div id="app">
            <div class="d-flex" id="wrapper">
                <!-- Page Content -->
                <div id="page-content-wrapper">
                    <main class="py-4">
                        @yield('content')
                    </main>
                </div>
            </div>
        </div>

        @if (isset($checkout))
            @include('partials.' . $checkout->campaign->partner->client->slug . '.footer')
        @endif

        @fluxScripts
    </body>

</html>
