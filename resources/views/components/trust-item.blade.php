@props([
    'title' => '',
    'description' => '',
    'icon' => 'shield',
])

<div class="flex items-start gap-4 rounded-3xl border border-slate-200/80 bg-white/80 px-4 py-4 sm:px-5">
    <span class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl border border-slate-200 bg-white text-accent-strong shadow-card-sm">
        @if ($icon === 'shield')
            <svg class="h-5 w-5" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                <path d="M10 2.5L15.5 4.5V9.8C15.5 13.1 13.2 16.1 10 17.5C6.8 16.1 4.5 13.1 4.5 9.8V4.5L10 2.5Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" />
                <path d="M7.6 10.1L9.2 11.8L12.6 8.2" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
        @elseif ($icon === 'scale')
            <svg class="h-5 w-5" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                <path d="M10 3V16.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" />
                <path d="M5 5.5H15" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" />
                <path d="M4.5 8L2.5 11.5H6.5L4.5 8Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round" />
                <path d="M15.5 8L13.5 11.5H17.5L15.5 8Z" stroke="currentColor" stroke-width="1.4" stroke-linejoin="round" />
            </svg>
        @elseif ($icon === 'spark')
            <svg class="h-5 w-5" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                <path d="M10 2.8L11.7 7L16 8.7L11.7 10.4L10 14.6L8.3 10.4L4 8.7L8.3 7L10 2.8Z" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" />
            </svg>
        @else
            <svg class="h-5 w-5" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                <path d="M5 4.5H15V15.5H5V4.5Z" stroke="currentColor" stroke-width="1.6" />
                <path d="M7.5 8H12.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
                <path d="M7.5 11H11" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
            </svg>
        @endif
    </span>

    <div class="space-y-1.5">
        <h3 class="text-sm font-semibold text-ink sm:text-base">{{ $title }}</h3>
        <p class="text-sm leading-6 text-slate-500">{{ $description }}</p>
    </div>
</div>
