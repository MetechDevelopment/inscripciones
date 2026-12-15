@props(['step', 'heading', 'description', 'icon'])

<section class="relative -my-4 flex min-h-svh items-center justify-center overflow-hidden bg-zinc-50 px-4 py-8 sm:px-6 sm:py-12 dark:bg-zinc-950"
    aria-labelledby="auth-heading">
    <div aria-hidden="true" class="bg-radial-[at_15%_20%] from-accent/10 pointer-events-none absolute inset-0 via-transparent to-transparent"></div>

    <div class="relative w-full max-w-5xl">
        <flux:card class="rounded-3xl! p-0! dark:bg-zinc-900! overflow-hidden shadow-xl shadow-zinc-900/5">
            <div class="grid lg:grid-cols-12">
                <aside class="relative overflow-hidden bg-zinc-900 p-6 sm:p-8 lg:col-span-5 lg:flex lg:flex-col lg:p-10">
                    <div aria-hidden="true" class="bg-linear-to-br to-accent/30 pointer-events-none absolute inset-0 from-transparent via-transparent">
                    </div>
                    <div aria-hidden="true" class="pointer-events-none absolute -bottom-40 -right-24 size-96 rounded-full border border-white/10">
                    </div>
                    <div aria-hidden="true" class="pointer-events-none absolute -bottom-28 -right-12 size-72 rounded-full border border-white/10">
                    </div>

                    <div class="relative flex items-center justify-between gap-6 lg:block">
                        <div class="dark max-w-56">
                            @if (is_file(public_path("img/logos/{$domain}_wht.svg")))
                                <x-sidebar.brand-logo :domain="$domain" :name="$partner?->name ?? config('app.name')" />
                            @else
                                <flux:heading size="lg" class="text-white!">{{ $partner?->name ?? config('app.name') }}</flux:heading>
                            @endif
                        </div>
                        <p class="text-xs font-medium uppercase tracking-widest text-white/60 lg:mt-4">Área de gestión</p>
                    </div>

                    <div class="relative hidden lg:mt-16 lg:block lg:flex-1">
                        <flux:heading level="2" class="text-4xl! leading-tight! font-semibold! text-white! tracking-tight">
                            Tu gestión,<br>en un solo lugar.
                        </flux:heading>
                        <p class="mt-5 max-w-xs text-sm leading-7 text-zinc-300">
                            Eventos, inscripciones y facturación. Todo lo que necesitas para el día a día de tu equipo.
                        </p>

                        <ol aria-label="Pasos de acceso" class="mt-10 space-y-5">
                            <li @if ($step === 1) aria-current="step" @endif class="flex items-center gap-3">
                                <span
                                    class="flex size-8 shrink-0 items-center justify-center rounded-full bg-white text-xs font-semibold text-zinc-900">
                                    @if ($step === 2)
                                        <flux:icon.check class="size-4" />
                                    @else
                                        1
                                    @endif
                                </span>
                                <span class="text-sm font-medium text-white">Tus credenciales</span>
                            </li>
                            <li @if ($step === 2) aria-current="step" @endif class="flex items-center gap-3">
                                <span @class([
                                    'flex size-8 shrink-0 items-center justify-center rounded-full text-xs font-semibold',
                                    'bg-white text-zinc-900' => $step === 2,
                                    'border border-white/25 text-white/60' => $step === 1,
                                ])>2</span>
                                <span @class([
                                    'text-sm font-medium',
                                    'text-white' => $step === 2,
                                    'text-white/60' => $step === 1,
                                ])>Verificación por email</span>
                            </li>
                        </ol>
                    </div>

                    <div class="relative mt-14 hidden items-center gap-2 text-xs text-zinc-300 lg:flex">
                        <flux:icon.shield-check class="size-4 shrink-0" />
                        <span>Un paso extra para proteger tu cuenta.</span>
                    </div>
                </aside>

                <div class="min-w-0 p-6 sm:p-10 lg:col-span-7 lg:p-12">
                    <div class="flex items-center justify-between gap-4">
                        <div class="bg-accent/10 text-accent-content flex size-12 items-center justify-center rounded-2xl">
                            <flux:icon :name="$icon" class="size-6" />
                        </div>
                        <flux:badge size="sm" color="zinc">Paso {{ $step }} de 2</flux:badge>
                    </div>

                    <div class="mt-6 space-y-3">
                        <flux:heading id="auth-heading" size="xl" level="1" class="text-2xl! sm:text-3xl! tracking-tight">
                            {{ $heading }}</flux:heading>
                        <flux:text class="leading-relaxed">{{ $description }}</flux:text>
                    </div>

                    <div class="mt-8">{{ $slot }}</div>
                </div>
            </div>
        </flux:card>

        <div class="mt-6 flex items-center justify-center gap-2 text-xs text-zinc-500 dark:text-zinc-400">
            <flux:icon.lock-closed class="size-3.5 shrink-0" />
            <span>Acceso exclusivo para el equipo interno</span>
        </div>
    </div>
</section>
