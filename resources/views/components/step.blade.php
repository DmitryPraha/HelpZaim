@props([
    'index' => '01',
    'title' => '',
    'description' => '',
    'detail' => '',
])

<x-card level="2" class="h-full">
    <div class="flex h-full flex-col gap-5">
        <div class="flex items-center justify-between gap-4">
            <span class="inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-950 text-sm font-semibold tracking-[0.18em] text-white">
                {{ $index }}
            </span>
            <span class="eyebrow">{{ trans('home.how.step_label', [], 'ru') }}</span>
        </div>

        <div class="space-y-3">
            <h3 class="balance text-2xl font-semibold">{{ $title }}</h3>
            <p class="text-base leading-7 text-slate-600">{{ $description }}</p>
        </div>

        <div class="mt-auto rounded-3xl border border-slate-200/80 bg-white/90 px-4 py-4 text-sm leading-6 text-slate-500">
            {{ $detail }}
        </div>
    </div>
</x-card>
