@props([
    'title' => '',
    'price' => '',
    'description' => '',
    'items' => [],
    'highlight' => false,
    'note' => null,
])

<x-card :level="$highlight ? '3' : '2'" class="{{ $highlight ? 'relative overflow-hidden' : '' }}">
    @if ($highlight)
        <div class="pointer-events-none absolute inset-x-0 top-0 h-24 bg-[linear-gradient(180deg,rgba(219,234,254,0.9),rgba(219,234,254,0))]"></div>
    @endif

    <div class="relative flex h-full flex-col gap-6">
        <div class="space-y-3">
            <div class="flex items-center justify-between gap-3">
                <h3 class="text-2xl font-semibold text-ink">{{ $title }}</h3>
                @if ($highlight)
                    <x-badge tone="accent">{{ trans('home.pricing.recommended', [], 'ru') }}</x-badge>
                @endif
            </div>

            <div class="flex items-end gap-2">
                <span class="text-4xl font-semibold leading-none text-ink sm:text-5xl">{{ $price }}</span>
                <span class="pb-1 text-sm font-medium text-slate-500">{{ trans('home.pricing.per_document', [], 'ru') }}</span>
            </div>

            <p class="text-base leading-7 text-slate-600">{{ $description }}</p>
        </div>

        <ul class="grid gap-3 text-sm leading-6 text-slate-600">
            @foreach ($items as $item)
                <li class="flex items-start gap-3">
                    <span class="mt-1 inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-accent-soft text-accent-strong">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 16 16" fill="none">
                            <path d="M3.5 8L6.5 11L12.5 5" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" />
                        </svg>
                    </span>
                    <span>{{ $item }}</span>
                </li>
            @endforeach
        </ul>

        @if ($note)
            <p class="mt-auto rounded-3xl border border-slate-200/80 bg-white/90 px-4 py-4 text-sm leading-6 text-slate-500">
                {{ $note }}
            </p>
        @endif
    </div>
</x-card>
