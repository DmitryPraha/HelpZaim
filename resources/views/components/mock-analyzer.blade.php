<x-card level="3" padding="none" class="overflow-hidden">
    <div class="border-b border-slate-200/80 px-5 py-5 sm:px-6">
        <div class="flex items-center justify-between gap-3">
            <div class="space-y-1">
                <p class="text-sm font-semibold text-ink">{{ trans('home.mock.file_name', [], 'ru') }}</p>
                <p class="text-xs uppercase tracking-[0.18em] text-slate-400">{{ trans('home.mock.file_meta', [], 'ru') }}</p>
            </div>

            <x-badge tone="success">{{ trans('home.mock.status', [], 'ru') }}</x-badge>
        </div>
    </div>

    <div class="grid gap-5 px-5 py-5 sm:px-6 sm:py-6">
        <div class="grid gap-5 lg:grid-cols-[1.25fr_0.75fr]">
            <div class="rounded-4xl bg-slate-950 px-5 py-5 text-white shadow-card sm:px-6">
                <div class="flex items-center justify-between gap-3">
                    <p class="text-sm font-semibold tracking-[0.18em] text-slate-300">{{ trans('home.mock.extractor_label', [], 'ru') }}</p>
                    <span class="inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs font-medium text-slate-200">
                        <span class="h-2 w-2 rounded-full bg-emerald-400"></span>
                        {{ trans('home.mock.extractor_state', [], 'ru') }}
                    </span>
                </div>

                <div class="mt-5 grid gap-3">
                    <div class="rounded-3xl border border-white/10 bg-white/5 px-4 py-4">
                        <p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-400">{{ trans('home.mock.detected_label', [], 'ru') }}</p>
                        <p class="mt-2 text-base font-semibold">{{ trans('home.mock.detected_title', [], 'ru') }}</p>
                        <p class="mt-2 text-sm leading-6 text-slate-300">{{ trans('home.mock.detected_text', [], 'ru') }}</p>
                    </div>
                    <div class="rounded-3xl border border-white/10 bg-white/5 px-4 py-4">
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-sm font-medium text-slate-200">{{ trans('home.mock.readiness', [], 'ru') }}</p>
                            <p class="text-sm font-semibold">{{ trans('home.mock.readiness_value', [], 'ru') }}</p>
                        </div>
                        <div class="mt-3 h-2 rounded-full bg-white/10">
                            <div class="h-2 w-4/5 rounded-full bg-gradient-to-r from-cyan-400 to-blue-400"></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="grid gap-4">
                <div class="rounded-4xl border border-slate-200/80 bg-white/90 px-4 py-4">
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-400">{{ trans('home.mock.refund_label', [], 'ru') }}</p>
                    <p class="mt-2 text-3xl font-semibold text-ink">{{ trans('home.mock.refund_value', [], 'ru') }}</p>
                    <p class="mt-2 text-sm leading-6 text-slate-500">{{ trans('home.mock.refund_hint', [], 'ru') }}</p>
                </div>

                <div class="rounded-4xl border border-slate-200/80 bg-slate-50 px-4 py-4">
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-400">{{ trans('home.mock.package_label', [], 'ru') }}</p>
                    <ul class="mt-3 grid gap-2 text-sm leading-6 text-slate-600">
                        <li>{{ trans('home.mock.package_item_one', [], 'ru') }}</li>
                        <li>{{ trans('home.mock.package_item_two', [], 'ru') }}</li>
                        <li>{{ trans('home.mock.package_item_three', [], 'ru') }}</li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="rounded-4xl border border-slate-200/80 bg-white/90 px-4 py-4 sm:px-5">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="text-sm font-semibold text-ink">{{ trans('home.mock.timeline_title', [], 'ru') }}</p>
                    <p class="text-sm leading-6 text-slate-500">{{ trans('home.mock.timeline_text', [], 'ru') }}</p>
                </div>
                <span class="inline-flex rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-500">
                    {{ trans('home.mock.timeline_eta', [], 'ru') }}
                </span>
            </div>
        </div>
    </div>
</x-card>
