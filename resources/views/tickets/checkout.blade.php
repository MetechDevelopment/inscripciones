<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Entradas de {{ $checkout->user->full_name }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        .qr svg {
            width: 100%;
        }
    </style>
</head>

@php
    $color = match ($checkout->registrations[0]->type) {
        'vip' => 'text-violet-500',
        'invitado' => 'text-red-500',
        'asociado' => 'text-blue-500',
        'expositor' => 'text-red-500',
        'ponente' => 'text-green-500',
        'premiado' => 'text-amber-400',
        default => 'text-black',
    };
    $bgcolor = str_replace('text-', 'bg-', $color);
@endphp

<body class="bg-white">
    <div class="flex flex-col items-center md:justify-center min-h-screen">
        <div class="max-w-md w-full h-full mx-auto z-10 rounded-3xl">
            <div class="flex flex-col relative rounded-3xl m-2 {{ $bgcolor }} pt-8">
                <div class="bg-gray-100 px-4 pb-4 pt-2 rounded-b-3xl">
                    <div class="flex-none sm:flex">
                        <div class="flex-auto justify-evenly">
                            {{-- <div class="flex items-center"> --}}
                            {{--     <div class="flex items-center my-1"> --}}
                            {{--         <span class="mr-3 w-8 h-8"> --}}
                            {{--             <img src="https://image.winudf.com/v2/image1/Y29tLmJldHMuYWlyaW5kaWEudWlfaWNvbl8xNTU0NTM4MzcxXzA0Mw/icon.png?w=&amp;fakeurl=1" --}}
                            {{--                 class="h-8 p-1"> --}}
                            {{--         </span> --}}
                            {{--         <h2 class="font-medium">Expansión</h2> --}}
                            {{--     </div> --}}
                            {{-- </div> --}}
                            <div class="flex flex-col justify-center text-sm mt-2">
                                @if ($checkout->products[0]->mode === 'presencial')
                                    <div class="w-48 mx-auto text-center qr">
                                        {{ SimpleSoftwareIO\QrCode\Facades\QrCode::format('svg')->size(200)->backgroundColor(243, 244, 246)->generate($checkout->token) }}
                                        <p class="mt-2">{{ $checkout->token }}</p>
                                    </div>
                                @else
                                    <h3 class="font-bold text-2xl text-center">
                                        Edición Online
                                    </h3>
                                @endif
                            </div>
                            <div class="border-b border-gray-300 border-dashed border-b-2 mb-5 pt-5">
                                <div class="absolute rounded-full w-5 h-5 bg-white -mt-2 -left-2"></div>
                                <div class="absolute rounded-full w-5 h-5 bg-white -mt-2 -right-2"></div>
                            </div>
                            <div class="flex items-center">
                                <div class="p-5">
                                    <h3 class="font-bold {{ $color }} text-2xl text-center">
                                        {{ $checkout->campaign->name }}
                                    </h3>
                                </div>
                            </div>
                            <div class="border-b border-gray-300 border-dashed border-b-2 mb-5 pt-5">
                                <div class="absolute rounded-full w-5 h-5 bg-white -mt-2 -left-2"></div>
                                <div class="absolute rounded-full w-5 h-5 bg-white -mt-2 -right-2"></div>
                            </div>
                            <div class="p-5 text-sm">
                                <div class="flex flex-col mb-5">
                                    <span class="text-sm text-gray-500">Asistente</span>
                                    <div class="font-semibold">{{ $checkout->user->full_name }}</div>
                                </div>
                                <div class="flex flex-col mb-5">
                                    @if ($checkout->products[0]->mode === 'presencial')
                                        <span class="text-sm text-gray-500">Lugar</span>
                                        <div class="font-semibold">{{ $checkout->products[0]->place }}</div>
                                    @else
                                        <span class="text-sm text-gray-500">URL</span>
                                        <div class="font-semibold">
                                            <a href="{{ $checkout->campaign->url }}"
                                                target="_blank">{{ $checkout->campaign->url }}</a>
                                        </div>
                                    @endif
                                </div>
                                <div class="flex justify-between">
                                    <div class="flex flex-col">
                                        <span class="text-sm text-gray-500">Fecha</span>
                                        <div class="font-semibold">
                                            {{ $checkout->products[0]->start_date->formatLocalized('%d %B') }}</div>
                                    </div>
                                    <div class="flex flex-col">
                                        <span class="text-sm text-gray-500">Hora</span>
                                        <div class="font-semibold">
                                            {{ $checkout->products[0]->start_date->format('H:i') }}h</div>
                                    </div>
                                </div>
                            </div>
                            @if ($checkout->registrations->count() > 1)
                                <div class="border-b border-gray-300 border-dashed border-b-2 mb-5 pt-5">
                                    <div class="absolute rounded-full w-5 h-5 bg-white -mt-2 -left-2"></div>
                                    <div class="absolute rounded-full w-5 h-5 bg-white -mt-2 -right-2"></div>
                                </div>
                                <div class="flex flex-col px-5 pt-3 text-sm">
                                    <span class="text-sm text-gray-500">Te has inscrito a las siguientes
                                        actividades:</span><br />
                                    @foreach ($checkout->registrations as $registration)
                                        @if ($registration->status === 'paid')
                                            <div class="flex gap-4">
                                                <span
                                                    class="text-red-500 w-10 text-right">{{ $registration->product->start_date->format('H:i') }}h</span>
                                                <div class="font-semibold">{{ $registration->product->name }}</div>
                                            </div>
                                        @endif
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
