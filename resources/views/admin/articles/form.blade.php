@extends('layouts.app')

@section('title', ($mode === 'create' ? 'Новая статья' : 'Редактирование статьи').' | Админка HelpZaim')
@section('robots', 'noindex,nofollow')

@php
    $highlights = old('highlights', $item['highlights'] ?? ['']);
    $sections = old('sections', $item['sections'] ?? [['title' => '', 'paragraphs' => '', 'list' => '']]);
    $faqRows = old('faq', $item['faq'] ?? [['question' => '', 'answer' => '']]);
    $caseItems = old('case_snapshot_items', $item['case_snapshot_items'] ?? ['']);
    $galleryExisting = old('gallery_existing', $item['gallery_existing'] ?? []);
    $galleryNew = old('gallery_new', $item['gallery_new'] ?? []);
    $articleGalleryRows = [];

    foreach ($galleryExisting as $index => $image) {
        $articleGalleryRows[] = [
            'kind' => 'existing',
            'index' => $index,
            'sort_order' => (int) ($image['sort_order'] ?? count($articleGalleryRows)),
            'image' => $image,
        ];
    }

    foreach ($galleryNew as $index => $image) {
        $articleGalleryRows[] = [
            'kind' => 'new',
            'index' => $index,
            'sort_order' => (int) ($image['sort_order'] ?? count($articleGalleryRows)),
            'image' => $image,
        ];
    }

    usort($articleGalleryRows, static fn (array $left, array $right): int => ($left['sort_order'] <=> $right['sort_order']) ?: (($left['kind'] <=> $right['kind']) ?: ($left['index'] <=> $right['index'])));
@endphp

@section('content')
    <section class="section-shell pb-24 pt-10 sm:pb-28 sm:pt-14">
        <div class="mx-auto max-w-6xl space-y-8">
            @include('admin.partials.nav', ['title' => $mode === 'create' ? 'Новая статья' : 'Редактирование статьи'])
            @include('admin.partials.flash')

            <form method="POST" action="{{ $mode === 'create' ? route('admin.articles.store') : route('admin.articles.update', ['slug' => $item['slug']]) }}" enctype="multipart/form-data" class="space-y-8">
                @csrf
                @if ($mode === 'edit')
                    @method('PATCH')
                @endif

                <div class="rounded-[1.75rem] border border-slate-200/80 bg-white/92 p-6 shadow-card-sm">
                    <div class="grid gap-5 md:grid-cols-2">
                        <x-input name="title" label="Заголовок" :value="$item['title']" required />
                        <x-input name="slug" label="Slug" :value="$item['slug']" :required="$mode === 'create'" @if($mode === 'edit') readonly @endif hint="{{ $mode === 'edit' ? 'Slug зафиксирован для этой записи, чтобы не ломать ссылки.' : 'Только латиница, цифры и дефисы.' }}" />
                        <x-input name="category" label="Категория" :value="$item['category']" required />
                        <div class="space-y-2">
                            <label for="cluster_slug" class="text-sm font-semibold text-ink">Кластер</label>
                            <select id="cluster_slug" name="cluster_slug" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]">
                                @foreach ($clusters as $cluster)
                                    <option value="{{ $cluster['slug'] }}" @selected(old('cluster_slug', $item['cluster_slug']) === $cluster['slug'])>{{ $cluster['label'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <x-input name="format" label="Формат" :value="$item['format']" hint="Например: Разбор кейса, Гид, Обзор." />
                        <x-input name="machine_date" type="date" label="Дата статьи" :value="$item['machine_date']" />
                        <x-input name="read_time" label="Время чтения" :value="$item['read_time']" hint="Можно оставить пустым, тогда чтение посчитается по тексту." />
                        <x-input name="proof_gallery_heading" label="Заголовок блока со скринами" :value="$item['proof_gallery_heading']" />
                    </div>

                    <label class="mt-5 flex items-center gap-3 text-sm text-slate-600">
                        <input type="checkbox" name="is_published" value="1" class="rounded border-slate-300" @checked(old('is_published', $item['is_published']))>
                        <span>Показывать статью на сайте</span>
                    </label>
                </div>

                <div class="rounded-[1.75rem] border border-slate-200/80 bg-white/92 p-6 shadow-card-sm space-y-5">
                    <x-input name="excerpt" label="Короткое описание" :value="$item['excerpt']" as="textarea" rows="4" />
                    <x-input name="intro" label="Вступление" :value="$item['intro']" as="textarea" rows="6" />
                </div>

                <div class="rounded-[1.75rem] border border-slate-200/80 bg-white/92 p-6 shadow-card-sm space-y-4">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <h2 class="text-[1.2rem] font-semibold text-ink">Коротко</h2>
                            <p class="text-sm text-slate-500">Одна строка = один тезис.</p>
                        </div>
                        <x-button type="button" variant="secondary" size="sm" data-repeater-add="highlights">Добавить пункт</x-button>
                    </div>
                    <div data-repeater-list="highlights" data-next-index="{{ count($highlights) }}">
                        @foreach ($highlights as $index => $highlight)
                            <div data-repeater-row class="mb-3 flex items-start gap-3">
                                <input type="text" name="highlights[{{ $index }}]" value="{{ $highlight }}" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]" placeholder="Короткий тезис">
                                <button type="button" data-repeater-remove class="rounded-[1rem] border border-slate-200 px-4 py-3 text-sm text-slate-500 transition hover:border-slate-300 hover:text-ink">Убрать</button>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="rounded-[1.75rem] border border-slate-200/80 bg-white/92 p-6 shadow-card-sm space-y-4">
                    <h2 class="text-[1.2rem] font-semibold text-ink">Суть кейса</h2>
                    <div class="grid gap-5 md:grid-cols-2">
                        <x-input name="case_snapshot_title" label="Заголовок блока" :value="$item['case_snapshot_title']" />
                        <x-input name="case_snapshot_eyebrow" label="Маленький label" :value="$item['case_snapshot_eyebrow']" />
                    </div>
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-sm text-slate-500">Пункты внутри блока.</p>
                        <x-button type="button" variant="secondary" size="sm" data-repeater-add="case-items">Добавить пункт</x-button>
                    </div>
                    <div data-repeater-list="case-items" data-next-index="{{ count($caseItems) }}">
                        @foreach ($caseItems as $index => $value)
                            <div data-repeater-row class="mb-3 flex items-start gap-3">
                                <input type="text" name="case_snapshot_items[{{ $index }}]" value="{{ $value }}" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]" placeholder="Пункт для блока">
                                <button type="button" data-repeater-remove class="rounded-[1rem] border border-slate-200 px-4 py-3 text-sm text-slate-500 transition hover:border-slate-300 hover:text-ink">Убрать</button>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="rounded-[1.75rem] border border-slate-200/80 bg-white/92 p-6 shadow-card-sm space-y-4">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <h2 class="text-[1.2rem] font-semibold text-ink">Секции статьи</h2>
                            <p class="text-sm text-slate-500">Абзацы разделяйте пустой строкой. Секции можно перетаскивать за ручку слева.</p>
                        </div>
                        <x-button type="button" variant="secondary" size="sm" data-repeater-add="sections">Добавить секцию</x-button>
                    </div>
                    <div class="admin-sortable-list space-y-4" data-repeater-list="sections" data-field-prefix="sections" data-sortable="true" data-next-index="{{ count($sections) }}">
                        @foreach ($sections as $index => $section)
                            <div data-repeater-row class="admin-sortable-row rounded-[1.25rem] border border-slate-200/80 p-4">
                                <div class="flex items-center justify-between gap-3">
                                    <div class="flex items-center gap-2 text-[0.72rem] font-semibold uppercase tracking-[0.16em] text-slate-400">
                                        <button type="button" data-drag-handle draggable="true" class="admin-drag-handle" aria-label="Перетащить секцию" title="Перетащить секцию">↕</button>
                                        <span>Порядок секции</span>
                                    </div>
                                    <button type="button" data-repeater-remove class="rounded-[1rem] border border-slate-200 px-4 py-2 text-sm text-slate-500 transition hover:border-slate-300 hover:text-ink">Убрать секцию</button>
                                </div>
                                <div class="mt-3 space-y-4">
                                    <x-input name="sections[{{ $index }}][title]" label="Заголовок секции" :value="$section['title'] ?? ''" />
                                    <x-input name="sections[{{ $index }}][paragraphs]" label="Абзацы" :value="$section['paragraphs'] ?? ''" as="textarea" rows="7" />
                                    <x-input name="sections[{{ $index }}][list]" label="Список" :value="$section['list'] ?? ''" as="textarea" rows="5" />
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="rounded-[1.75rem] border border-slate-200/80 bg-white/92 p-6 shadow-card-sm space-y-4">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <h2 class="text-[1.2rem] font-semibold text-ink">FAQ</h2>
                            <p class="text-sm text-slate-500">Вопрос и ответ для страницы статьи.</p>
                        </div>
                        <x-button type="button" variant="secondary" size="sm" data-repeater-add="faq">Добавить вопрос</x-button>
                    </div>
                    <div data-repeater-list="faq" data-next-index="{{ count($faqRows) }}">
                        @foreach ($faqRows as $index => $row)
                            <div data-repeater-row class="mb-4 rounded-[1.25rem] border border-slate-200/80 p-4">
                                <div class="flex justify-end">
                                    <button type="button" data-repeater-remove class="rounded-[1rem] border border-slate-200 px-4 py-2 text-sm text-slate-500 transition hover:border-slate-300 hover:text-ink">Убрать вопрос</button>
                                </div>
                                <div class="mt-3 space-y-4">
                                    <x-input name="faq[{{ $index }}][question]" label="Вопрос" :value="$row['question'] ?? ''" />
                                    <x-input name="faq[{{ $index }}][answer]" label="Ответ" :value="$row['answer'] ?? ''" as="textarea" rows="5" />
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="rounded-[1.75rem] border border-slate-200/80 bg-white/92 p-6 shadow-card-sm space-y-4">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <h2 class="text-[1.2rem] font-semibold text-ink">Фото и скрины</h2>
                            <p class="text-sm text-slate-500">Фото можно перетаскивать и ставить в нужный порядок прямо в форме.</p>
                        </div>
                        <x-button type="button" variant="secondary" size="sm" data-repeater-add="gallery-items">Добавить фото</x-button>
                    </div>

                    <div class="admin-sortable-list space-y-4" data-repeater-list="gallery-items" data-mixed-prefixes="true" data-add-prefix="gallery_new" data-next-index="{{ count($galleryNew) }}">
                        @foreach ($articleGalleryRows as $galleryRow)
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
                    <x-button href="{{ route('admin.articles.index') }}" variant="secondary">Назад к списку</x-button>
                    @if ($mode === 'edit')
                        <x-button href="{{ route('admin.articles.preview', ['slug' => $item['slug']]) }}" variant="secondary" target="_blank" rel="noopener noreferrer">Предпросмотр</x-button>
                    @else
                        <p class="mr-auto self-center text-sm text-slate-500">Предпросмотр появится после первого сохранения статьи.</p>
                    @endif
                    <x-button type="submit">{{ $mode === 'create' ? 'Сохранить статью' : 'Обновить статью' }}</x-button>
                </div>
            </form>
        </div>
    </section>

    <template data-repeater-template="highlights">
        <div data-repeater-row class="mb-3 flex items-start gap-3">
            <input type="text" name="highlights[__INDEX__]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]" placeholder="Короткий тезис">
            <button type="button" data-repeater-remove class="rounded-[1rem] border border-slate-200 px-4 py-3 text-sm text-slate-500 transition hover:border-slate-300 hover:text-ink">Убрать</button>
        </div>
    </template>

    <template data-repeater-template="case-items">
        <div data-repeater-row class="mb-3 flex items-start gap-3">
            <input type="text" name="case_snapshot_items[__INDEX__]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]" placeholder="Пункт для блока">
            <button type="button" data-repeater-remove class="rounded-[1rem] border border-slate-200 px-4 py-3 text-sm text-slate-500 transition hover:border-slate-300 hover:text-ink">Убрать</button>
        </div>
    </template>

    <template data-repeater-template="sections">
        <div data-repeater-row class="admin-sortable-row rounded-[1.25rem] border border-slate-200/80 p-4">
            <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-2 text-[0.72rem] font-semibold uppercase tracking-[0.16em] text-slate-400">
                    <button type="button" data-drag-handle draggable="true" class="admin-drag-handle" aria-label="Перетащить секцию" title="Перетащить секцию">↕</button>
                    <span>Порядок секции</span>
                </div>
                <button type="button" data-repeater-remove class="rounded-[1rem] border border-slate-200 px-4 py-2 text-sm text-slate-500 transition hover:border-slate-300 hover:text-ink">Убрать секцию</button>
            </div>
            <div class="mt-3 space-y-4">
                <div class="space-y-2"><label class="text-sm font-semibold text-ink">Заголовок секции</label><input type="text" name="sections[__INDEX__][title]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]"></div>
                <div class="space-y-2"><label class="text-sm font-semibold text-ink">Абзацы</label><textarea name="sections[__INDEX__][paragraphs]" rows="7" class="ring-focus w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 py-3 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]"></textarea></div>
                <div class="space-y-2"><label class="text-sm font-semibold text-ink">Список</label><textarea name="sections[__INDEX__][list]" rows="5" class="ring-focus w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 py-3 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]"></textarea></div>
            </div>
        </div>
    </template>

    <template data-repeater-template="faq">
        <div data-repeater-row class="mb-4 rounded-[1.25rem] border border-slate-200/80 p-4">
            <div class="flex justify-end">
                <button type="button" data-repeater-remove class="rounded-[1rem] border border-slate-200 px-4 py-2 text-sm text-slate-500 transition hover:border-slate-300 hover:text-ink">Убрать вопрос</button>
            </div>
            <div class="mt-3 space-y-4">
                <div class="space-y-2"><label class="text-sm font-semibold text-ink">Вопрос</label><input type="text" name="faq[__INDEX__][question]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]"></div>
                <div class="space-y-2"><label class="text-sm font-semibold text-ink">Ответ</label><textarea name="faq[__INDEX__][answer]" rows="5" class="ring-focus w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 py-3 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]"></textarea></div>
            </div>
        </div>
    </template>

    <template data-repeater-template="gallery-items">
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
