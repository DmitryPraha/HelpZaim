@extends('layouts.app')

@section('title', ($mode === 'create' ? 'Новый кейс' : 'Редактирование кейса').' | Админка HelpZaim')
@section('robots', 'noindex,nofollow')

@php
    $whatWeDid = old('what_we_did', $item['what_we_did'] ?? ['']);
    $proofDates = old('proof_dates', $item['proof_dates'] ?? ['']);
    $breakdown = old('breakdown', $item['breakdown'] ?? [['label' => '', 'amount' => '']]);
    $galleryExisting = old('gallery_existing', $item['gallery_existing'] ?? []);
    $galleryNew = old('gallery_new', $item['gallery_new'] ?? []);
    $caseGalleryRows = [];

    foreach ($galleryExisting as $index => $image) {
        $caseGalleryRows[] = [
            'kind' => 'existing',
            'index' => $index,
            'sort_order' => (int) ($image['sort_order'] ?? count($caseGalleryRows)),
            'image' => $image,
        ];
    }

    foreach ($galleryNew as $index => $image) {
        $caseGalleryRows[] = [
            'kind' => 'new',
            'index' => $index,
            'sort_order' => (int) ($image['sort_order'] ?? count($caseGalleryRows)),
            'image' => $image,
        ];
    }

    usort($caseGalleryRows, static fn (array $left, array $right): int => ($left['sort_order'] <=> $right['sort_order']) ?: (($left['kind'] <=> $right['kind']) ?: ($left['index'] <=> $right['index'])));
@endphp

@section('content')
    <section class="section-shell pb-24 pt-10 sm:pb-28 sm:pt-14">
        <div class="mx-auto max-w-6xl space-y-8">
            @include('admin.partials.nav', ['title' => $mode === 'create' ? 'Новый кейс' : 'Редактирование кейса'])
            @include('admin.partials.flash')

            <form method="POST" action="{{ $mode === 'create' ? route('admin.cases.store') : route('admin.cases.update', ['slug' => $item['slug']]) }}" enctype="multipart/form-data" class="space-y-8">
                @csrf
                @if ($mode === 'edit')
                    @method('PATCH')
                @endif

                <div class="rounded-[1.75rem] border border-slate-200/80 bg-white/92 p-6 shadow-card-sm">
                    <div class="grid gap-5 md:grid-cols-2">
                        <x-input name="title" label="Заголовок" :value="$item['title']" required />
                        <x-input name="slug" label="Slug" :value="$item['slug']" :required="$mode === 'create'" @if($mode === 'edit') readonly @endif />
                        <x-input name="company_brand" label="Компания / бренд" :value="$item['company_brand']" />
                        <x-input name="marker" label="Маркер в документах" :value="$item['marker']" />
                        <div class="space-y-2">
                            <label for="company_type" class="text-sm font-semibold text-ink">Тип компании</label>
                            <select id="company_type" name="company_type" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]">
                                @foreach (['mfo' => 'МФО', 'bank' => 'Банк', 'other' => 'Другое'] as $value => $label)
                                    <option value="{{ $value }}" @selected(old('company_type', $item['company_type']) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="space-y-2">
                            <label for="product_type" class="text-sm font-semibold text-ink">Тип продукта</label>
                            <select id="product_type" name="product_type" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]">
                                @foreach (['mfo' => 'МФО', 'credit' => 'Кредит', 'mortgage' => 'Ипотека', 'auto' => 'Автокредит'] as $value => $label)
                                    <option value="{{ $value }}" @selected(old('product_type', $item['product_type']) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <x-input name="amount_disputed" label="Сумма в споре" :value="$item['amount_disputed']" inputmode="decimal" />
                        <x-input name="amount_refunded" label="Сумма возврата" :value="$item['amount_refunded']" inputmode="decimal" />
                        <x-input name="extra_fee" label="Стоимость работы" :value="$item['extra_fee']" inputmode="decimal" />
                        <x-input name="net_result" label="Чистыми осталось" :value="$item['net_result']" inputmode="decimal" />
                        <x-input name="timeline_days" label="Срок возврата (дней)" :value="$item['timeline_days']" inputmode="numeric" />
                        <x-input name="cta" label="Текст CTA" :value="$item['cta']" />
                    </div>

                    <label class="mt-5 flex items-center gap-3 text-sm text-slate-600">
                        <input type="checkbox" name="is_published" value="1" class="rounded border-slate-300" @checked(old('is_published', $item['is_published']))>
                        <span>Показывать кейс на сайте</span>
                    </label>
                </div>

                <div class="rounded-[1.75rem] border border-slate-200/80 bg-white/92 p-6 shadow-card-sm space-y-5">
                    <x-input name="situation" label="Ситуация" :value="$item['situation']" as="textarea" rows="6" />
                    <x-input name="result" label="Итог" :value="$item['result']" as="textarea" rows="5" />
                </div>

                <div class="rounded-[1.75rem] border border-slate-200/80 bg-white/92 p-6 shadow-card-sm space-y-4">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <h2 class="text-[1.2rem] font-semibold text-ink">Что сделали</h2>
                            <p class="text-sm text-slate-500">Один шаг на строку.</p>
                        </div>
                        <x-button type="button" variant="secondary" size="sm" data-repeater-add="what-we-did">Добавить шаг</x-button>
                    </div>
                    <div data-repeater-list="what-we-did" data-next-index="{{ count($whatWeDid) }}">
                        @foreach ($whatWeDid as $index => $step)
                            <div data-repeater-row class="mb-3 flex items-start gap-3">
                                <input type="text" name="what_we_did[{{ $index }}]" value="{{ $step }}" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]" placeholder="Шаг работы">
                                <button type="button" data-repeater-remove class="rounded-[1rem] border border-slate-200 px-4 py-3 text-sm text-slate-500 transition hover:border-slate-300 hover:text-ink">Убрать</button>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="grid gap-8 lg:grid-cols-2">
                    <div class="rounded-[1.75rem] border border-slate-200/80 bg-white/92 p-6 shadow-card-sm space-y-4">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <h2 class="text-[1.2rem] font-semibold text-ink">Даты поступлений</h2>
                                <p class="text-sm text-slate-500">Если возврат шёл несколькими операциями.</p>
                            </div>
                            <x-button type="button" variant="secondary" size="sm" data-repeater-add="proof-dates">Добавить дату</x-button>
                        </div>
                        <div data-repeater-list="proof-dates" data-next-index="{{ count($proofDates) }}">
                            @foreach ($proofDates as $index => $value)
                                <div data-repeater-row class="mb-3 flex items-start gap-3">
                                    <input type="text" name="proof_dates[{{ $index }}]" value="{{ $value }}" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]" placeholder="Например: 9 апреля 2026">
                                    <button type="button" data-repeater-remove class="rounded-[1rem] border border-slate-200 px-4 py-3 text-sm text-slate-500 transition hover:border-slate-300 hover:text-ink">Убрать</button>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="rounded-[1.75rem] border border-slate-200/80 bg-white/92 p-6 shadow-card-sm space-y-4">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <h2 class="text-[1.2rem] font-semibold text-ink">Разбивка суммы</h2>
                                <p class="text-sm text-slate-500">Для кейсов, где возврат шёл несколькими частями.</p>
                            </div>
                            <x-button type="button" variant="secondary" size="sm" data-repeater-add="breakdown">Добавить строку</x-button>
                        </div>
                        <div data-repeater-list="breakdown" data-next-index="{{ count($breakdown) }}">
                            @foreach ($breakdown as $index => $row)
                                <div data-repeater-row class="mb-3 grid gap-3 md:grid-cols-[minmax(0,1fr)_12rem_auto] md:items-end">
                                    <x-input name="breakdown[{{ $index }}][label]" label="Описание" :value="$row['label'] ?? ''" />
                                    <x-input name="breakdown[{{ $index }}][amount]" label="Сумма" :value="$row['amount'] ?? ''" inputmode="decimal" />
                                    <button type="button" data-repeater-remove class="rounded-[1rem] border border-slate-200 px-4 py-3 text-sm text-slate-500 transition hover:border-slate-300 hover:text-ink">Убрать</button>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="rounded-[1.75rem] border border-slate-200/80 bg-white/92 p-6 shadow-card-sm space-y-4">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <h2 class="text-[1.2rem] font-semibold text-ink">Фото и скрины</h2>
                            <p class="text-sm text-slate-500">Скрины возврата, письма и операции можно перетаскивать и ставить в нужный порядок.</p>
                        </div>
                        <x-button type="button" variant="secondary" size="sm" data-repeater-add="case-gallery-items">Добавить фото</x-button>
                    </div>

                    <div class="admin-sortable-list space-y-4" data-repeater-list="case-gallery-items" data-mixed-prefixes="true" data-add-prefix="gallery_new" data-next-index="{{ count($galleryNew) }}">
                        @foreach ($caseGalleryRows as $galleryRow)
                            @php($index = $galleryRow['index'])
                            @php($image = $galleryRow['image'])
                            @if ($galleryRow['kind'] === 'existing')
                                <div data-repeater-row data-field-prefix="gallery_existing" class="admin-sortable-row rounded-[1.25rem] border border-slate-200/80 p-4">
                                    <div class="flex items-center justify-between gap-3">
                                        <div class="flex items-center gap-2 text-[0.72rem] font-semibold uppercase tracking-[0.16em] text-slate-400">
                                            <button type="button" data-drag-handle draggable="true" class="admin-drag-handle" aria-label="Перетащить фото" title="Перетащить фото">↕</button>
                                            <span>Порядок фото</span>
                                        </div>
                                        <button type="button" data-repeater-remove class="rounded-[1rem] border border-slate-200 px-4 py-2 text-sm text-slate-500 transition hover:border-slate-300 hover:text-ink">Убрать фото</button>
                                    </div>
                                    <div class="mt-4 flex flex-col gap-4 lg:flex-row">
                                        <div class="w-full max-w-[12rem] overflow-hidden rounded-[1rem] border border-slate-200 bg-slate-50">
                                            <img src="{{ $image['image_path'] }}" alt="" class="h-auto w-full object-cover">
                                        </div>
                                        <div class="flex-1 space-y-4">
                                            <input type="hidden" name="gallery_existing[{{ $index }}][image_path]" value="{{ $image['image_path'] }}">
                                            <input type="hidden" name="gallery_existing[{{ $index }}][sort_order]" value="{{ $galleryRow['sort_order'] }}" data-sort-order-input>
                                            <div class="grid gap-4 md:grid-cols-2">
                                                <x-input name="gallery_existing[{{ $index }}][eyebrow]" label="Label" :value="$image['eyebrow'] ?? ''" />
                                                <x-input name="gallery_existing[{{ $index }}][alt]" label="Alt" :value="$image['alt'] ?? ''" />
                                                <x-input name="gallery_existing[{{ $index }}][company_name]" label="Компания" :value="$image['company_name'] ?? ''" />
                                                <x-input name="gallery_existing[{{ $index }}][refund_date]" label="Дата возврата" :value="$image['refund_date'] ?? ''" />
                                            </div>
                                            <x-input name="gallery_existing[{{ $index }}][caption]" label="Подпись" :value="$image['caption'] ?? ''" as="textarea" rows="4" />
                                        </div>
                                    </div>
                                </div>
                            @else
                                <div data-repeater-row data-field-prefix="gallery_new" class="admin-sortable-row rounded-[1.25rem] border border-dashed border-slate-200/90 p-4">
                                    <div class="flex items-center justify-between gap-3">
                                        <div class="flex items-center gap-2 text-[0.72rem] font-semibold uppercase tracking-[0.16em] text-slate-400">
                                            <button type="button" data-drag-handle draggable="true" class="admin-drag-handle" aria-label="Перетащить фото" title="Перетащить фото">↕</button>
                                            <span>Порядок фото</span>
                                        </div>
                                        <button type="button" data-repeater-remove class="rounded-[1rem] border border-slate-200 px-4 py-2 text-sm text-slate-500 transition hover:border-slate-300 hover:text-ink">Убрать слот</button>
                                    </div>
                                    <div class="mt-4 space-y-4">
                                        <input type="hidden" name="gallery_new[{{ $index }}][sort_order]" value="{{ $galleryRow['sort_order'] }}" data-sort-order-input>
                                        <x-input name="gallery_new[{{ $index }}][file]" type="file" label="Файл" accept="image/*" />
                                        <div class="grid gap-4 md:grid-cols-2">
                                            <x-input name="gallery_new[{{ $index }}][eyebrow]" label="Label" :value="$image['eyebrow'] ?? ''" />
                                            <x-input name="gallery_new[{{ $index }}][alt]" label="Alt" :value="$image['alt'] ?? ''" />
                                            <x-input name="gallery_new[{{ $index }}][company_name]" label="Компания" :value="$image['company_name'] ?? ''" />
                                            <x-input name="gallery_new[{{ $index }}][refund_date]" label="Дата возврата" :value="$image['refund_date'] ?? ''" />
                                        </div>
                                        <x-input name="gallery_new[{{ $index }}][caption]" label="Подпись" :value="$image['caption'] ?? ''" as="textarea" rows="4" />
                                    </div>
                                </div>
                            @endif
                        @endforeach
                    </div>
                </div>

                <div class="flex flex-wrap justify-end gap-3">
                    <x-button href="{{ route('admin.cases.index') }}" variant="secondary">Назад к списку</x-button>
                    @if ($mode === 'edit')
                        <x-button href="{{ route('admin.cases.preview', ['slug' => $item['slug']]) }}" variant="secondary" target="_blank" rel="noopener noreferrer">Предпросмотр</x-button>
                    @else
                        <p class="mr-auto self-center text-sm text-slate-500">Предпросмотр появится после первого сохранения кейса.</p>
                    @endif
                    <x-button type="submit">{{ $mode === 'create' ? 'Сохранить кейс' : 'Обновить кейс' }}</x-button>
                </div>
            </form>
        </div>
    </section>

    <template data-repeater-template="what-we-did">
        <div data-repeater-row class="mb-3 flex items-start gap-3">
            <input type="text" name="what_we_did[__INDEX__]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]" placeholder="Шаг работы">
            <button type="button" data-repeater-remove class="rounded-[1rem] border border-slate-200 px-4 py-3 text-sm text-slate-500 transition hover:border-slate-300 hover:text-ink">Убрать</button>
        </div>
    </template>

    <template data-repeater-template="proof-dates">
        <div data-repeater-row class="mb-3 flex items-start gap-3">
            <input type="text" name="proof_dates[__INDEX__]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]" placeholder="Например: 9 апреля 2026">
            <button type="button" data-repeater-remove class="rounded-[1rem] border border-slate-200 px-4 py-3 text-sm text-slate-500 transition hover:border-slate-300 hover:text-ink">Убрать</button>
        </div>
    </template>

    <template data-repeater-template="breakdown">
        <div data-repeater-row class="mb-3 grid gap-3 md:grid-cols-[minmax(0,1fr)_12rem_auto] md:items-end">
            <div class="space-y-2"><label class="text-sm font-semibold text-ink">Описание</label><input type="text" name="breakdown[__INDEX__][label]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]"></div>
            <div class="space-y-2"><label class="text-sm font-semibold text-ink">Сумма</label><input type="text" name="breakdown[__INDEX__][amount]" inputmode="decimal" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]"></div>
            <button type="button" data-repeater-remove class="rounded-[1rem] border border-slate-200 px-4 py-3 text-sm text-slate-500 transition hover:border-slate-300 hover:text-ink">Убрать</button>
        </div>
    </template>

    <template data-repeater-template="case-gallery-items">
        <div data-repeater-row data-field-prefix="gallery_new" class="admin-sortable-row rounded-[1.25rem] border border-dashed border-slate-200/90 p-4">
            <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-2 text-[0.72rem] font-semibold uppercase tracking-[0.16em] text-slate-400">
                    <button type="button" data-drag-handle draggable="true" class="admin-drag-handle" aria-label="Перетащить фото" title="Перетащить фото">↕</button>
                    <span>Порядок фото</span>
                </div>
                <button type="button" data-repeater-remove class="rounded-[1rem] border border-slate-200 px-4 py-2 text-sm text-slate-500 transition hover:border-slate-300 hover:text-ink">Убрать слот</button>
            </div>
            <div class="mt-4 space-y-4">
                <input type="hidden" name="gallery_new[__INDEX__][sort_order]" value="__INDEX__" data-sort-order-input>
                <div class="space-y-2"><label class="text-sm font-semibold text-ink">Файл</label><input type="file" name="gallery_new[__INDEX__][file]" accept="image/*" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]"></div>
                <div class="grid gap-4 md:grid-cols-2">
                    <div class="space-y-2"><label class="text-sm font-semibold text-ink">Label</label><input type="text" name="gallery_new[__INDEX__][eyebrow]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]"></div>
                    <div class="space-y-2"><label class="text-sm font-semibold text-ink">Alt</label><input type="text" name="gallery_new[__INDEX__][alt]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]"></div>
                    <div class="space-y-2"><label class="text-sm font-semibold text-ink">Компания</label><input type="text" name="gallery_new[__INDEX__][company_name]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]"></div>
                    <div class="space-y-2"><label class="text-sm font-semibold text-ink">Дата возврата</label><input type="text" name="gallery_new[__INDEX__][refund_date]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]"></div>
                </div>
                <div class="space-y-2"><label class="text-sm font-semibold text-ink">Подпись</label><textarea name="gallery_new[__INDEX__][caption]" rows="4" class="ring-focus w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 py-3 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]"></textarea></div>
            </div>
        </div>
    </template>
@endsection

@include('admin.partials.repeater-script')
