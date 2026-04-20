@props([
    'items' => [],
])

<div {{ $attributes->merge(['class' => 'faq-stack']) }}>
    @foreach ($items as $item)
        <x-accordion :question="$item['question'] ?? ''">
            {{ $item['answer'] ?? '' }}
        </x-accordion>
    @endforeach
</div>
