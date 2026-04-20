@extends('layouts.app')

@section('title', $layout['label'].' | Админка HelpZaim')
@section('robots', 'noindex,nofollow')

@php
    $blocks = old('blocks', $layout['blocks'] ?? []);
    $widthOptions = $visualOptions['width'] ?? [];
    $spacingOptions = $visualOptions['spacing'] ?? [];
    $titleSizeOptions = $visualOptions['title_size'] ?? [];
    $surfaceOptions = $visualOptions['surface'] ?? [];
    $alignOptions = $visualOptions['align'] ?? [];
    $buttonVariantOptions = $visualOptions['button_variant'] ?? [];
    $articleSelectionTypes = $articleSelectionTypes ?? [];
    $caseSelectionTypes = $caseSelectionTypes ?? [];
    $articleOptions = $articleOptions ?? [];
    $caseOptions = $caseOptions ?? [];
@endphp

@section('content')
    <section class="section-shell pb-24 pt-10 sm:pb-28 sm:pt-14">
        <div class="mx-auto max-w-6xl space-y-8">
            @include('admin.partials.nav', ['title' => 'Страница: '.$layout['label']])
            @include('admin.partials.flash')

            <form method="POST" action="{{ route('admin.pages.update', ['page' => $layout['key']]) }}" class="space-y-8">
                @csrf
                @method('PATCH')

                <div class="rounded-[1.75rem] border border-slate-200/80 bg-white/92 p-6 shadow-card-sm">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="space-y-1">
                            <p class="text-[0.72rem] font-semibold uppercase tracking-[0.18em] text-slate-400">Публичная страница</p>
                            <h2 class="text-[1.2rem] font-semibold text-ink">{{ $layout['label'] }}</h2>
                            <p class="text-sm text-slate-500">Сейчас настраиваем именно порядок и состав блоков страницы <span class="font-mono text-xs">{{ $layout['public_url'] }}</span>.</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <x-button href="{{ $layout['public_url'] }}" variant="secondary" size="sm" target="_blank" rel="noopener noreferrer">Открыть страницу</x-button>
                            <x-button href="{{ route('admin.pages.index') }}" variant="secondary" size="sm">Назад к списку</x-button>
                        </div>
                    </div>
                </div>

                <div class="rounded-[1.75rem] border border-slate-200/80 bg-white/92 p-6 shadow-card-sm space-y-5">
                    <h2 class="text-[1.2rem] font-semibold text-ink">SEO и заголовок страницы</h2>
                    <div class="grid gap-5 md:grid-cols-2">
                        <x-input name="page_title" label="Внутреннее название страницы" :value="$layout['page_title']" />
                        <x-input name="meta_title" label="Meta title" :value="$layout['meta_title']" />
                    </div>
                    <x-input name="meta_description" label="Meta description" :value="$layout['meta_description']" as="textarea" rows="4" />
                </div>

                <div class="rounded-[1.75rem] border border-slate-200/80 bg-white/92 p-6 shadow-card-sm space-y-4">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <h2 class="text-[1.2rem] font-semibold text-ink">Блоки страницы</h2>
                            <p class="text-sm text-slate-500">Можно менять порядок блоков, отключать их, переписывать тексты и выбирать безопасные визуальные пресеты без ручного CSS.</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <p class="rounded-full bg-slate-100 px-4 py-2 text-xs font-semibold uppercase tracking-[0.16em] text-slate-500">{{ $layout['public_url'] }}</p>
                            <x-button type="button" variant="secondary" size="sm" data-repeater-add="page-blocks">Добавить блок</x-button>
                        </div>
                    </div>

                    <div class="admin-sortable-list space-y-4" data-repeater-list="page-blocks" data-field-prefix="blocks" data-sortable="true" data-next-index="{{ count($blocks) }}">
                        @foreach ($blocks as $index => $block)
                            <div data-repeater-row class="admin-sortable-row rounded-[1.25rem] border border-slate-200/80 p-4">
                                <div class="flex flex-wrap items-center justify-between gap-3">
                                    <div class="flex items-center gap-2 text-[0.72rem] font-semibold uppercase tracking-[0.16em] text-slate-400">
                                        <button type="button" data-drag-handle draggable="true" class="admin-drag-handle" aria-label="Перетащить блок" title="Перетащить блок">↕</button>
                                        <span>Порядок блока</span>
                                    </div>
                                    <div class="flex items-center gap-4">
                                        <label class="flex items-center gap-2 text-sm text-slate-600">
                                            <input type="hidden" name="blocks[{{ $index }}][is_enabled]" value="0">
                                            <input type="checkbox" name="blocks[{{ $index }}][is_enabled]" value="1" class="rounded border-slate-300" @checked(! empty($block['is_enabled']))>
                                            <span>Показывать</span>
                                        </label>
                                        <button type="button" data-repeater-remove class="rounded-[1rem] border border-slate-200 px-4 py-2 text-sm text-slate-500 transition hover:border-slate-300 hover:text-ink">Убрать блок</button>
                                    </div>
                                </div>

                                <div class="mt-4 grid gap-4 md:grid-cols-2">
                                    <div class="space-y-2">
                                        <label class="text-sm font-semibold text-ink">Тип блока</label>
                                        <select name="blocks[{{ $index }}][type]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]">
                                            @foreach ($blockTypes as $type => $label)
                                                <option value="{{ $type }}" @selected(($block['type'] ?? '') === $type)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <x-input name="blocks[{{ $index }}][limit]" label="Лимит карточек" :value="$block['limit'] ?? ''" inputmode="numeric" hint="Для подборок и списков. Можно оставить пустым." />
                                </div>

                                <div class="mt-4 rounded-[1.1rem] border border-slate-200/80 bg-slate-50/80 p-4">
                                    <div class="mb-3 space-y-1">
                                        <h3 class="text-sm font-semibold text-ink">Внешний вид блока</h3>
                                        <p class="text-xs leading-5 text-slate-500">Только готовые настройки: ширина, отступы, фон, выравнивание и стиль CTA. Так страницу нельзя случайно развалить.</p>
                                    </div>

                                    <div class="grid gap-4 md:grid-cols-3">
                                        <div class="space-y-2">
                                            <label class="text-sm font-semibold text-ink">Ширина</label>
                                            <select name="blocks[{{ $index }}][width]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/92 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]">
                                                @foreach ($widthOptions as $value => $label)
                                                    <option value="{{ $value }}" @selected(($block['width'] ?? '') === $value)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="space-y-2">
                                            <label class="text-sm font-semibold text-ink">Воздух вокруг блока</label>
                                            <select name="blocks[{{ $index }}][spacing]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/92 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]">
                                                @foreach ($spacingOptions as $value => $label)
                                                    <option value="{{ $value }}" @selected(($block['spacing'] ?? '') === $value)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="space-y-2">
                                            <label class="text-sm font-semibold text-ink">Размер заголовка</label>
                                            <select name="blocks[{{ $index }}][title_size]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/92 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]">
                                                @foreach ($titleSizeOptions as $value => $label)
                                                    <option value="{{ $value }}" @selected(($block['title_size'] ?? '') === $value)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="space-y-2">
                                            <label class="text-sm font-semibold text-ink">Поверхность</label>
                                            <select name="blocks[{{ $index }}][surface]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/92 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]">
                                                @foreach ($surfaceOptions as $value => $label)
                                                    <option value="{{ $value }}" @selected(($block['surface'] ?? '') === $value)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="space-y-2">
                                            <label class="text-sm font-semibold text-ink">Выравнивание</label>
                                            <select name="blocks[{{ $index }}][align]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/92 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]">
                                                @foreach ($alignOptions as $value => $label)
                                                    <option value="{{ $value }}" @selected(($block['align'] ?? '') === $value)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="space-y-2">
                                            <label class="text-sm font-semibold text-ink">Стиль кнопок</label>
                                            <select name="blocks[{{ $index }}][button_variant]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/92 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]">
                                                @foreach ($buttonVariantOptions as $value => $label)
                                                    <option value="{{ $value }}" @selected(($block['button_variant'] ?? '') === $value)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                </div>

                                <div class="mt-4 grid gap-4 md:grid-cols-2">
                                    <x-input name="blocks[{{ $index }}][title]" label="Заголовок блока" :value="$block['title'] ?? ''" />
                                    <x-input name="blocks[{{ $index }}][title_cluster]" label="Заголовок в режиме кластера" :value="$block['title_cluster'] ?? ''" hint="Для подборки и списка статей внутри кластера." />
                                </div>

                                <div class="mt-4 grid gap-4 md:grid-cols-2">
                                    <x-input name="blocks[{{ $index }}][description]" label="Описание блока" :value="$block['description'] ?? ''" as="textarea" rows="4" />
                                    <x-input name="blocks[{{ $index }}][description_cluster]" label="Описание в режиме кластера" :value="$block['description_cluster'] ?? ''" as="textarea" rows="4" />
                                </div>

                                <div class="mt-4 grid gap-4 md:grid-cols-2">
                                    <x-input name="blocks[{{ $index }}][primary_label]" label="Primary CTA label" :value="$block['primary_label'] ?? ''" />
                                    <x-input name="blocks[{{ $index }}][primary_url]" label="Primary CTA URL" :value="$block['primary_url'] ?? ''" />
                                    <x-input name="blocks[{{ $index }}][secondary_label]" label="Secondary CTA label" :value="$block['secondary_label'] ?? ''" />
                                    <x-input name="blocks[{{ $index }}][secondary_url]" label="Secondary CTA URL" :value="$block['secondary_url'] ?? ''" />
                                </div>

                                <div class="mt-4 grid gap-4 lg:grid-cols-2">
                                    <div class="space-y-2">
                                        <label class="text-sm font-semibold text-ink">Конкретные статьи для блока</label>
                                        <p class="text-xs leading-5 text-slate-500">
                                            Работает для подборок статей. Если ничего не выбрать, блок возьмёт стандартную подборку по логике страницы.
                                        </p>
                                        <select
                                            name="blocks[{{ $index }}][selected_article_slugs][]"
                                            multiple
                                            size="8"
                                            class="ring-focus w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/92 px-4 py-3 text-sm text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)] {{ in_array($block['type'] ?? '', $articleSelectionTypes, true) ? '' : 'opacity-60' }}"
                                        >
                                            @foreach ($articleOptions as $option)
                                                <option
                                                    value="{{ $option['slug'] }}"
                                                    @selected(in_array($option['slug'], $block['selected_article_slugs'] ?? [], true))
                                                >
                                                    {{ $option['title'] }}@if(! empty($option['meta'])) · {{ $option['meta'] }}@endif
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>

                                    <div class="space-y-2">
                                        <label class="text-sm font-semibold text-ink">Конкретные кейсы для блока</label>
                                        <p class="text-xs leading-5 text-slate-500">
                                            Работает для блоков кейсов. Если список пустой, блок покажет стандартный каталог или витрину.
                                        </p>
                                        <select
                                            name="blocks[{{ $index }}][selected_case_slugs][]"
                                            multiple
                                            size="8"
                                            class="ring-focus w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/92 px-4 py-3 text-sm text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)] {{ in_array($block['type'] ?? '', $caseSelectionTypes, true) ? '' : 'opacity-60' }}"
                                        >
                                            @foreach ($caseOptions as $option)
                                                <option
                                                    value="{{ $option['slug'] }}"
                                                    @selected(in_array($option['slug'], $block['selected_case_slugs'] ?? [], true))
                                                >
                                                    {{ $option['title'] }}@if(! empty($option['meta'])) · {{ $option['meta'] }}@endif
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div class="flex flex-wrap justify-end gap-3">
                    <x-button href="{{ $layout['public_url'] }}" variant="secondary" target="_blank" rel="noopener noreferrer">Открыть блог</x-button>
                    <x-button type="submit">Сохранить страницу</x-button>
                </div>
            </form>
        </div>
    </section>
@endsection

<template data-repeater-template="page-blocks">
    <div data-repeater-row class="admin-sortable-row rounded-[1.25rem] border border-slate-200/80 p-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-2 text-[0.72rem] font-semibold uppercase tracking-[0.16em] text-slate-400">
                <button type="button" data-drag-handle draggable="true" class="admin-drag-handle" aria-label="Перетащить блок" title="Перетащить блок">↕</button>
                <span>Порядок блока</span>
            </div>
            <div class="flex items-center gap-4">
                <label class="flex items-center gap-2 text-sm text-slate-600">
                    <input type="hidden" name="blocks[__INDEX__][is_enabled]" value="0">
                    <input type="checkbox" name="blocks[__INDEX__][is_enabled]" value="1" class="rounded border-slate-300" checked>
                    <span>Показывать</span>
                </label>
                <button type="button" data-repeater-remove class="rounded-[1rem] border border-slate-200 px-4 py-2 text-sm text-slate-500 transition hover:border-slate-300 hover:text-ink">Убрать блок</button>
            </div>
        </div>

        <div class="mt-4 grid gap-4 md:grid-cols-2">
            <div class="space-y-2">
                <label class="text-sm font-semibold text-ink">Тип блока</label>
                <select name="blocks[__INDEX__][type]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]">
                    @foreach ($blockTypes as $type => $label)
                        <option value="{{ $type }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="space-y-2">
                <label class="text-sm font-semibold text-ink">Лимит карточек</label>
                <input type="text" name="blocks[__INDEX__][limit]" inputmode="numeric" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]">
            </div>
        </div>

        <div class="mt-4 rounded-[1.1rem] border border-slate-200/80 bg-slate-50/80 p-4">
            <div class="mb-3 space-y-1">
                <h3 class="text-sm font-semibold text-ink">Внешний вид блока</h3>
                <p class="text-xs leading-5 text-slate-500">Готовые настройки вместо свободного CSS.</p>
            </div>

            <div class="grid gap-4 md:grid-cols-3">
                <div class="space-y-2">
                    <label class="text-sm font-semibold text-ink">Ширина</label>
                    <select name="blocks[__INDEX__][width]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/92 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]">
                        @foreach ($widthOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="space-y-2">
                    <label class="text-sm font-semibold text-ink">Воздух вокруг блока</label>
                    <select name="blocks[__INDEX__][spacing]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/92 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]">
                        @foreach ($spacingOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="space-y-2">
                    <label class="text-sm font-semibold text-ink">Размер заголовка</label>
                    <select name="blocks[__INDEX__][title_size]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/92 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]">
                        @foreach ($titleSizeOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="space-y-2">
                    <label class="text-sm font-semibold text-ink">Поверхность</label>
                    <select name="blocks[__INDEX__][surface]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/92 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]">
                        @foreach ($surfaceOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="space-y-2">
                    <label class="text-sm font-semibold text-ink">Выравнивание</label>
                    <select name="blocks[__INDEX__][align]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/92 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]">
                        @foreach ($alignOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="space-y-2">
                    <label class="text-sm font-semibold text-ink">Стиль кнопок</label>
                    <select name="blocks[__INDEX__][button_variant]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/92 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]">
                        @foreach ($buttonVariantOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        <div class="mt-4 grid gap-4 md:grid-cols-2">
            <div class="space-y-2">
                <label class="text-sm font-semibold text-ink">Заголовок блока</label>
                <input type="text" name="blocks[__INDEX__][title]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]">
            </div>
            <div class="space-y-2">
                <label class="text-sm font-semibold text-ink">Заголовок в режиме кластера</label>
                <input type="text" name="blocks[__INDEX__][title_cluster]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]">
            </div>
        </div>

        <div class="mt-4 grid gap-4 md:grid-cols-2">
            <div class="space-y-2">
                <label class="text-sm font-semibold text-ink">Описание блока</label>
                <textarea name="blocks[__INDEX__][description]" rows="4" class="ring-focus w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 py-3 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]"></textarea>
            </div>
            <div class="space-y-2">
                <label class="text-sm font-semibold text-ink">Описание в режиме кластера</label>
                <textarea name="blocks[__INDEX__][description_cluster]" rows="4" class="ring-focus w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 py-3 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]"></textarea>
            </div>
        </div>

        <div class="mt-4 grid gap-4 md:grid-cols-2">
            <div class="space-y-2">
                <label class="text-sm font-semibold text-ink">Primary CTA label</label>
                <input type="text" name="blocks[__INDEX__][primary_label]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]">
            </div>
            <div class="space-y-2">
                <label class="text-sm font-semibold text-ink">Primary CTA URL</label>
                <input type="text" name="blocks[__INDEX__][primary_url]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]">
            </div>
            <div class="space-y-2">
                <label class="text-sm font-semibold text-ink">Secondary CTA label</label>
                <input type="text" name="blocks[__INDEX__][secondary_label]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]">
            </div>
            <div class="space-y-2">
                <label class="text-sm font-semibold text-ink">Secondary CTA URL</label>
                <input type="text" name="blocks[__INDEX__][secondary_url]" class="ring-focus h-12 w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/82 px-4 text-[16px] text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]">
            </div>
        </div>

        <div class="mt-4 grid gap-4 lg:grid-cols-2">
            <div class="space-y-2">
                <label class="text-sm font-semibold text-ink">Конкретные статьи для блока</label>
                <p class="text-xs leading-5 text-slate-500">Работает для подборок статей. Если список пуст, останется стандартная логика страницы.</p>
                <select name="blocks[__INDEX__][selected_article_slugs][]" multiple size="8" class="ring-focus w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/92 px-4 py-3 text-sm text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]">
                    @foreach ($articleOptions as $option)
                        <option value="{{ $option['slug'] }}">{{ $option['title'] }}@if(! empty($option['meta'])) · {{ $option['meta'] }}@endif</option>
                    @endforeach
                </select>
            </div>
            <div class="space-y-2">
                <label class="text-sm font-semibold text-ink">Конкретные кейсы для блока</label>
                <p class="text-xs leading-5 text-slate-500">Работает для блоков кейсов. Если список пуст, будет использован стандартный набор.</p>
                <select name="blocks[__INDEX__][selected_case_slugs][]" multiple size="8" class="ring-focus w-full rounded-[1rem] border border-[rgba(17,24,39,0.08)] bg-white/92 px-4 py-3 text-sm text-ink shadow-[0_10px_30px_rgba(16,24,40,0.04)]">
                    @foreach ($caseOptions as $option)
                        <option value="{{ $option['slug'] }}">{{ $option['title'] }}@if(! empty($option['meta'])) · {{ $option['meta'] }}@endif</option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>
</template>

@include('admin.partials.repeater-script')
