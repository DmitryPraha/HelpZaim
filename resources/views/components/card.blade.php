@props([
    'level' => '1',
    'padding' => 'md',
])

@php
    $levels = [
        '1' => 'surface-1 border border-white/80 shadow-[0_10px_30px_rgba(16,24,40,0.06)] backdrop-blur-[16px]',
        '2' => 'surface-2 border border-white/80 shadow-[0_24px_80px_rgba(16,24,40,0.10)] backdrop-blur-[16px]',
        '3' => 'surface-3 border border-white/86 shadow-[0_40px_100px_rgba(16,24,40,0.14)] backdrop-blur-[16px]',
    ];
    $paddings = [
        'none' => '',
        'sm' => 'p-5 sm:p-6',
        'md' => 'p-5 sm:p-6 lg:p-7',
        'lg' => 'p-6 sm:p-7 lg:p-8',
    ];
    $classString = trim(
        ($levels[(string) $level] ?? $levels['1'])
        .' rounded-[1.9rem] '
        .($paddings[$padding] ?? $paddings['md'])
    );
@endphp

<div {{ $attributes->merge(['class' => $classString]) }}>
    {{ $slot }}
</div>
