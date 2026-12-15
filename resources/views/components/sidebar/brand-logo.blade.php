@props(['domain', 'name' => null])

@php
    $lightLogo = asset("img/logos/{$domain}.svg");
    $darkLogo = asset("img/logos/{$domain}_wht.svg");
@endphp

<div {{ $attributes->class('flex h-8 w-full items-center') }} aria-label="{{ $name }}">
    <img src="{{ $lightLogo }}" alt="{{ $name }}" class="block h-8 w-auto max-w-full dark:hidden">
    <img src="{{ $darkLogo }}" alt="{{ $name }}" class="hidden h-8 w-auto max-w-full dark:block">
</div>
