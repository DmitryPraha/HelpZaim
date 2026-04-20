@props([
    'tone' => 'neutral',
])

@php
    $tones = [
        'neutral' => 'border border-[rgba(17,24,39,0.08)] bg-white/86 text-slate-600 shadow-[0_10px_30px_rgba(16,24,40,0.04)]',
        'accent' => 'border border-[rgba(17,24,39,0.08)] bg-white/92 text-slate-700 shadow-[0_10px_30px_rgba(16,24,40,0.04)]',
        'success' => 'border border-emerald-200/90 bg-emerald-50/88 text-emerald-800',
        'danger' => 'border border-rose-200/90 bg-rose-50/88 text-rose-800',
    ];
    $classString = trim(
        'inline-flex items-center gap-2 rounded-full px-3 py-1.5 text-[11px] font-semibold uppercase tracking-[0.18em] '
        .($tones[$tone] ?? $tones['neutral'])
    );
@endphp

<span {{ $attributes->merge(['class' => $classString]) }}>
    {{ $slot }}
</span>
