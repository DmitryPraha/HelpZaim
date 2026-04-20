@props([
    'tone' => 'info',
    'title' => null,
])

@php
    $tones = [
        'info' => 'border-sky-100 bg-sky-50 text-sky-900',
        'success' => 'border-emerald-100 bg-emerald-50 text-emerald-900',
        'warning' => 'border-amber-100 bg-amber-50 text-amber-900',
        'danger' => 'border-rose-100 bg-rose-50 text-rose-900',
    ];
@endphp

<div {{ $attributes->merge(['class' => 'rounded-3xl border px-4 py-4 text-sm leading-6 '.($tones[$tone] ?? $tones['info'])]) }}>
    @if($title)
        <p class="font-semibold">{{ $title }}</p>
    @endif
    <div @class([$title ? 'mt-1' : ''])>{{ $slot }}</div>
</div>
