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
        <div class="flex min-h-screen flex-col items-center md:justify-center">
            <div class="z-10 mx-auto h-full w-full max-w-md rounded-3xl">
                <div class="{{ $bgcolor }} relative m-2 flex flex-col rounded-3xl pt-8">
                    <div class="rounded-b-3xl bg-gray-100 px-4 pb-4 pt-2">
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
                                <div class="mt-2 flex flex-col justify-center text-sm">
                                    @if ($checkout->products[0]->mode === 'presencial')
                                        <div class="qr mx-auto w-48 text-center">
                                            {{ DefectiveCode\QrCode\Laravel\Facades\QrCode::format('svg')->size(200)->backgroundColor(243, 244, 246)->generate($checkout->token) }}
                                            <p class="mt-2">{{ $checkout->token }}</p>
                                        </div>
                                    @else
                                        <h3 class="text-center text-2xl font-bold">
                                            Edición Online
                                        </h3>
                                    @endif
                                </div>
                                <div class="mb-5 border-b border-b-2 border-dashed border-gray-300 pt-5">
                                    <div class="absolute -left-2 -mt-2 h-5 w-5 rounded-full bg-white"></div>
                                    <div class="absolute -right-2 -mt-2 h-5 w-5 rounded-full bg-white"></div>
                                </div>
                                <div class="flex items-center">
                                    <div class="p-5">
                                        <h3 class="{{ $color }} text-center text-2xl font-bold">
                                            {{ $checkout->campaign->name }}
                                        </h3>
                                    </div>
                                </div>
                                <div class="mb-5 border-b border-b-2 border-dashed border-gray-300 pt-5">
                                    <div class="absolute -left-2 -mt-2 h-5 w-5 rounded-full bg-white"></div>
                                    <div class="absolute -right-2 -mt-2 h-5 w-5 rounded-full bg-white"></div>
                                </div>
                                <div class="p-5 text-sm">
                                    <div class="mb-5 flex flex-col">
                                        <span class="text-sm text-gray-500">Asistente</span>
                                        <div class="font-semibold">{{ $checkout->user->full_name }}</div>
                                    </div>
                                    <div class="mb-5 flex flex-col">
                                        @if ($checkout->products[0]->mode === 'presencial')
                                            <span class="text-sm text-gray-500">Lugar</span>
                                            <div class="font-semibold">{{ $checkout->products[0]->place }}</div>
                                        @else
                                            <span class="text-sm text-gray-500">URL</span>
                                            <div class="font-semibold">
                                                <a href="{{ $checkout->campaign->url }}" target="_blank">{{ $checkout->campaign->url }}</a>
                                            </div>
                                        @endif
                                    </div>
                                    <div class="flex justify-between">
                                        <div class="flex flex-col">
                                            <span class="text-sm text-gray-500">Fecha</span>
                                            <div class="font-semibold">
                                                {{ $checkout->products[0]->start_date->translatedFormat('d F') }}</div>
                                        </div>
                                        <div class="flex flex-col">
                                            <span class="text-sm text-gray-500">Hora</span>
                                            <div class="font-semibold">
                                                {{ $checkout->products[0]->start_date->format('H:i') }}h</div>
                                        </div>
                                    </div>
                                </div>
                                @if ($checkout->registrations->count() > 1)
                                    <div class="mb-5 border-b border-b-2 border-dashed border-gray-300 pt-5">
                                        <div class="absolute -left-2 -mt-2 h-5 w-5 rounded-full bg-white"></div>
                                        <div class="absolute -right-2 -mt-2 h-5 w-5 rounded-full bg-white"></div>
                                    </div>
                                    <div class="flex flex-col px-5 pt-3 text-sm">
                                        <span class="text-sm text-gray-500">Te has inscrito a las siguientes
                                            actividades:</span><br />
                                        @foreach ($checkout->registrations as $registration)
                                            @if ($registration->status === 'paid')
                                                <div class="flex gap-4">
                                                    <span
                                                        class="w-10 text-right text-red-500">{{ $registration->product->start_date->format('H:i') }}h</span>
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
