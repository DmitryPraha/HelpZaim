@props([
    'steps' => [],
    'class' => '',
])

<div {{ $attributes->merge(['class' => trim('line-list '.$class)]) }}>
    @foreach ($steps as $step)
        <div class="line-item">
            <p class="line-item-title">{{ $step['label'] ?? '01' }}. {{ $step['title'] ?? '' }}</p>
            <p class="line-item-copy">{{ $step['description'] ?? '' }}</p>
        </div>
    @endforeach
</div>
