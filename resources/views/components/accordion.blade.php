@props([
    'id' => null,
    'question' => '',
])

@php
    use Illuminate\Support\Str;

    $panelId = $id ?: 'accordion-'.Str::ulid();
@endphp

<div {{ $attributes->merge(['class' => 'simple-divider']) }}>
    <h3>
        <button
            id="{{ $panelId }}-trigger"
            type="button"
            class="ring-focus flex w-full items-start justify-between gap-4 text-left"
            aria-expanded="false"
            aria-controls="{{ $panelId }}"
            onclick="const expanded=this.getAttribute('aria-expanded')==='true'; const panel=document.getElementById('{{ $panelId }}'); this.setAttribute('aria-expanded', String(!expanded)); panel.classList.toggle('hidden', expanded); panel.classList.toggle('block', !expanded);"
        >
            <span class="pr-4 text-[1.16rem] font-semibold leading-8 text-ink sm:text-[1.24rem]">{{ $question }}</span>
            <span class="mt-1 inline-flex h-8 w-8 shrink-0 items-center justify-center text-slate-400" aria-hidden="true">
                <svg class="h-4 w-4" viewBox="0 0 16 16" fill="none">
                    <path d="M4 6.5L8 10L12 6.5" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" />
                </svg>
            </span>
        </button>
    </h3>

    <div
        id="{{ $panelId }}"
        class="hidden pb-2"
        role="region"
        aria-labelledby="{{ $panelId }}-trigger"
    >
        <div class="pt-2 text-[1.02rem] leading-8 text-slate-700">
            {{ $slot }}
        </div>
    </div>
</div>
