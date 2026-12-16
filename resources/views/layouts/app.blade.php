<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="{{ $domain }} h-full antialiased"
    data-tenant="{{ \Spatie\Multitenancy\Models\Tenant::current()?->domain }}">

    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Laravel') }}</title>

        <link rel="dns-prefetch" href="//fonts.gstatic.com">
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
        <link href="https://code.ionicframework.com/ionicons/2.0.1/css/ionicons.min.css" rel="stylesheet">
        <link href="https://cdn.lineicons.com/3.0/lineicons.css" rel="stylesheet">
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @fluxAppearance
    </head>

    <body class="domain-{{ $domain }} min-h-screen bg-white antialiased dark:bg-zinc-800">
        <div id="app" class="min-h-dvh">
            @auth
                <flux:sidebar sticky collapsible class="border-r border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
                    <flux:sidebar.header>
                        <flux:sidebar.brand href="{{ route('dashboard') }}" id="logo" class="w-full">
                            <x-slot name="logo" class="h-8 w-full max-w-28">
                                <x-sidebar.brand-logo :domain="$domain" :name="$partner?->name ?? config('app.name', 'Laravel')" />
                            </x-slot>

                            {{-- <x-slot name="name"> --}}
                            {{--     {{ $partner?->name ?? config('app.name', 'Laravel') }} --}}
                            {{-- </x-slot> --}}
                        </flux:sidebar.brand>

                        <flux:sidebar.collapse class="in-data-flux-sidebar-on-desktop:not-in-data-flux-sidebar-collapsed-desktop:-mr-2" />
                    </flux:sidebar.header>

                    <x-sidebar.partner-switcher />

                    <flux:sidebar.nav>
                        <flux:sidebar.item icon="home" href="{{ route('dashboard') }}" :current="request()->routeIs('dashboard')">
                            Inicio
                        </flux:sidebar.item>

                        <flux:sidebar.item icon="briefcase" href="{{ route('products.index') }}" :current="request()->routeIs('products.*')">
                            Productos
                        </flux:sidebar.item>

                        @if (Auth::user()->role === 'superadmin')
                            <flux:sidebar.item icon="megaphone" href="{{ route('campaigns.index') }}" :current="request()->routeIs('campaigns.*')">
                                Campañas
                            </flux:sidebar.item>

                            <flux:sidebar.item icon="building-office-2" href="{{ route('partners.index') }}" :current="request()->routeIs('partners.*')">
                                Cabeceras
                            </flux:sidebar.item>
                        @endif

                        @can('viewAny', \App\Models\User::class)
                            <flux:sidebar.item icon="users" href="{{ route('users.index', ['role' => 'customer']) }}" :current="request()->routeIs('users.*')">
                                Usuarios
                            </flux:sidebar.item>
                        @endcan

                        @if (Auth::user()->role === 'financial' || Auth::user()->role === 'superadmin')
                            <flux:sidebar.item icon="banknotes" href="{{ route('invoices.index') }}" :current="request()->routeIs('invoices.*')">
                                Facturación
                            </flux:sidebar.item>
                        @endif
                    </flux:sidebar.nav>

                    <flux:sidebar.spacer />

                    <flux:dropdown position="top" align="start" class="max-lg:hidden">
                        <flux:sidebar.profile
                            avatar="https://ui-avatars.com/api/?name={{ urlencode(Auth::user()->name . ' ' . Auth::user()->last_name) }}&background=e5e7eb&color=111827"
                            name="{{ Auth::user()->name }}" />

                        <flux:menu>
                            <flux:menu.item icon="building-office-2" disabled>
                                {{ strtoupper($domain) }}
                            </flux:menu.item>

                            <flux:menu.separator />

                            @if (in_array(Auth::user()->role, ['admin', 'financial', 'superadmin'], true))
                                <flux:menu.item icon="key" href="{{ route('account.password.edit') }}">
                                    Cambiar contraseña
                                </flux:menu.item>
                            @endif

                            <form id="logout-form-desktop" action="{{ route('logout') }}" method="POST">
                                @csrf
                                <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle">
                                    Cerrar sesión
                                </flux:menu.item>
                            </form>
                        </flux:menu>
                    </flux:dropdown>
                </flux:sidebar>

                <flux:header class="lg:hidden">
                    <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

                    <flux:spacer />

                    <flux:dropdown position="top" align="start">
                        <flux:profile
                            avatar="https://ui-avatars.com/api/?name={{ urlencode(Auth::user()->name . ' ' . Auth::user()->last_name) }}&background=e5e7eb&color=111827"
                            name="{{ Auth::user()->name }}" />

                        <flux:menu>
                            <flux:menu.item icon="building-office-2" disabled>
                                {{ strtoupper($domain) }}
                            </flux:menu.item>

                            <flux:menu.separator />

                            @if (in_array(Auth::user()->role, ['admin', 'financial', 'superadmin'], true))
                                <flux:menu.item icon="key" href="{{ route('account.password.edit') }}">
                                    Cambiar contraseña
                                </flux:menu.item>
                            @endif

                            <form id="logout-form-mobile" action="{{ route('logout') }}" method="POST">
                                @csrf
                                <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle">
                                    Cerrar sesión
                                </flux:menu.item>
                            </form>
                        </flux:menu>
                    </flux:dropdown>
                </flux:header>

                <flux:main class="space-y-8 bg-transparent">
                    @yield('content')
                </flux:main>
            @else
                <main class="py-4">
                    @yield('content')
                </main>
            @endauth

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
                                        <li class="list-inline-item"><a class="text-xs-center" target="_blank"
                                                href="{{ route('terminos-y-condiciones', ['c' => $checkout->campaign->public_id]) }}">Términos
                                                y condiciones</a></li>
                                    @endif
                                    <li class="list-inline-item"><a class="text-xs-center" href="javascript:Didomi.preferences.show()">Politica
                                            de cookies</a></li>
                                </ul>
                            </div>
                        </div>
                    </div>
                </footer>
            @endguest
        </div>

        @livewireScripts
        @fluxScripts
        @yield('scripts')
    </body>

</html>
