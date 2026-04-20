@props([
    'size' => 'shell',
])

@php
    $sizes = [
        'shell' => 'section-shell',
        'lg' => 'mx-auto max-w-7xl px-4 sm:px-6 lg:px-8',
        'md' => 'mx-auto max-w-5xl px-4 sm:px-6 lg:px-8',
        'sm' => 'mx-auto max-w-3xl px-4 sm:px-6',
    ];
@endphp

<div {{ $attributes->merge(['class' => $sizes[$size] ?? $sizes['shell']]) }}>
    {{ $slot }}
</div>
