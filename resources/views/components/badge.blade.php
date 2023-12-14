@props(['value'])

@php
    $status = match ($value) {
        'accepted' => 'info',
        'paid' => 'success',
        'denied' => 'danger',
        'cancelled' => 'dark',
        'pending' => 'warning',
        default => 'light',
    };
@endphp

<span class="badge badge-pill badge-{{ $status }}">{{ $value }}</span>
