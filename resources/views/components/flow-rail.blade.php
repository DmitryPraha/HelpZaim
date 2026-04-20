@props([
    'items' => [],
])

<nav {{ $attributes->merge(['class' => 'stage-rail']) }} aria-label="Статус сценария">
    @foreach ($items as $item)
        @php
            $state = $item['state'] ?? 'pending';
            $stateClass = match ($state) {
                'complete' => 'stage-node-complete',
                'active' => 'stage-node-active',
                default => 'stage-node-pending',
            };
        @endphp
        <div class="stage-node {{ $stateClass }}">
            <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-2xl border text-xs font-semibold tracking-[0.16em]">
                {{ $item['step'] ?? sprintf('%02d', $loop->iteration) }}
            </span>
            <div class="min-w-0">
                <p class="truncate text-sm font-semibold">{{ $item['title'] ?? '' }}</p>
            </div>
        </div>
    @endforeach
</nav>
