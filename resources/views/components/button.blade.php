@props([
    'href' => null,
    'variant' => 'primary',
    'size' => 'md',
    'type' => 'button',
])

@php
    $baseClasses = 'ring-focus inline-flex items-center justify-center gap-2 rounded-[1rem] font-semibold tracking-[-0.02em] transition duration-200 disabled:pointer-events-none disabled:opacity-50';
    $variantClasses = [
        'primary' => 'btn',
        'signal' => 'btn',
        'secondary' => 'btn-ghost',
        'tertiary' => 'text-slate-600 hover:text-ink',
    ];
    $sizeClasses = [
        'sm' => 'min-h-11 px-5 py-2.5 text-sm',
        'md' => 'min-h-[3.15rem] px-6 py-3 text-sm sm:text-[0.97rem]',
        'lg' => 'min-h-[3.5rem] px-7 py-4 text-[0.98rem] sm:text-base',
    ];
    $classString = trim(
        $baseClasses
        .' '.($variantClasses[$variant] ?? $variantClasses['primary'])
        .' '.($sizeClasses[$size] ?? $sizeClasses['md'])
    );
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classString]) }}>
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classString]) }}>
        {{ $slot }}
    </button>
@endif
