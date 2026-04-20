@extends('layouts.app')

@php
    $pageLayout = $pageLayout ?? [];
    $faqBlocks = array_values(array_filter(
        is_array($pageLayout['blocks'] ?? null) ? $pageLayout['blocks'] : [],
        static fn (array $block): bool => ! empty($block['is_enabled'])
    ));
    $buttonVariantMap = [
        'primary' => ['primary' => 'primary', 'secondary' => 'secondary'],
        'secondary' => ['primary' => 'secondary', 'secondary' => 'tertiary'],
        'ghost' => ['primary' => 'tertiary', 'secondary' => 'tertiary'],
    ];
@endphp

@section('title', $pageLayout['meta_title'] ?? ($faqPage['meta']['title'] ?? 'Вопросы | HelpZaim'))
@section('description', $pageLayout['meta_description'] ?? ($faqPage['meta']['description'] ?? ''))

@section('content')
    <section class="section-shell pb-24 pt-10 sm:pb-28 sm:pt-14">
        <div class="page-stream">
            @foreach ($faqBlocks as $block)
                @php
                    $blockWidth = $block['width'] ?? 'regular';
                    $blockSpacing = $block['spacing'] ?? 'md';
                    $blockTitleSize = $block['title_size'] ?? 'lg';
                    $blockSurface = $block['surface'] ?? 'plain';
                    $blockAlign = $block['align'] ?? 'left';
                    $blockButtonPreset = $buttonVariantMap[$block['button_variant'] ?? 'primary'] ?? $buttonVariantMap['primary'];

                    $blockSectionClass = 'managed-page-block managed-page-block--spacing-'.$blockSpacing;
                    $blockContainerClass = 'managed-page-block__container managed-page-block__container--'.$blockWidth;
                    $blockShellClass = 'managed-page-block__shell managed-page-block__shell--surface-'.$blockSurface;
                    $blockHeadClass = 'managed-page-block__head managed-page-block__head--align-'.$blockAlign;
                    $blockCopyClass = 'managed-page-block__copy managed-page-block__copy--align-'.$blockAlign;
                    $blockActionsClass = 'managed-page-block__actions managed-page-block__actions--align-'.$blockAlign;
                    $blockTitleHeroClass = 'managed-page-block__title managed-page-block__title--hero managed-page-block__title--'.$blockTitleSize;
                    $blockTitleSectionClass = 'managed-page-block__title managed-page-block__title--section managed-page-block__title--'.$blockTitleSize;
                @endphp

                @switch($block['type'])
                    @case('faq_hero')
                        <section class="{{ $blockSectionClass }}">
                            <div class="{{ $blockContainerClass }}">
                                <div class="{{ $blockShellClass }}">
                                    <div class="managed-page-block__stack">
                                        <p class="eyebrow">{{ $pageLayout['page_title'] ?? ($faqPage['hero']['eyebrow'] ?? 'Частые вопросы') }}</p>
                                        <h1 class="{{ $blockTitleHeroClass }}">{{ $block['title'] ?? ($faqPage['hero']['title'] ?? '') }}</h1>
                                        <p class="{{ $blockCopyClass }}">{{ $block['description'] ?? ($faqPage['hero']['description'] ?? '') }}</p>
                                    </div>
                                </div>
                            </div>
                        </section>
                        @break

                    @case('faq_topics')
                        @if (! empty($faqPage['topics'] ?? []))
                            <section class="{{ $blockSectionClass }}">
                                <div class="{{ $blockContainerClass }}">
                                    <div class="{{ $blockShellClass }}">
                                        <div class="{{ $blockHeadClass }}">
                                            <p class="eyebrow">Направления</p>
                                            <h2 class="{{ $blockTitleSectionClass }}">{{ $block['title'] ?? 'Если вопрос уже упирается в конкретную историю' }}</h2>
                                            @if (! empty($block['description']))
                                                <p>{{ $block['description'] }}</p>
                                            @endif
                                        </div>

                                        <div class="line-list mt-10">
                                            @foreach (($faqPage['topics'] ?? []) as $topic)
                                                <div class="line-item">
                                                    <p class="line-item-title">{{ $topic['title'] ?? '' }}</p>
                                                    <p class="line-item-copy">{{ $topic['description'] ?? '' }}</p>
                                                    <div class="pt-1">
                                                        <x-button href="{{ $topic['href'] ?? route('contact') }}" variant="{{ $blockButtonPreset['primary'] }}" size="sm">Открыть направление</x-button>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </section>
                        @endif
                        @break

                    @case('faq_items')
                        <section class="{{ $blockSectionClass }}">
                            <div class="{{ $blockContainerClass }}">
                                <div class="{{ $blockShellClass }}">
                                    <div class="{{ $blockHeadClass }}">
                                        <p class="eyebrow">Вопросы до обращения</p>
                                        <h2 class="{{ $blockTitleSectionClass }}">{{ $block['title'] ?? 'До первого сообщения обычно спрашивают вот это' }}</h2>
                                        @if (! empty($block['description']))
                                            <p>{{ $block['description'] }}</p>
                                        @endif
                                    </div>

                                    <div class="mt-10">
                                        @include('partials.public-faq-stack', ['items' => $faqPage['faqs'] ?? []])
                                    </div>
                                </div>
                            </div>
                        </section>
                        @break

                    @case('faq_analysis')
                        <section class="{{ $blockSectionClass }}">
                            <div class="{{ $blockContainerClass }}">
                                <div class="{{ $blockShellClass }}">
                                    <div class="{{ $blockHeadClass }}">
                                        <p class="eyebrow">Почему цена после просмотра</p>
                                        <h2 class="{{ $blockTitleSectionClass }}">{{ $block['title'] ?? ($faqPage['analysis']['title'] ?? '') }}</h2>
                                        <p>{{ $block['description'] ?? ($faqPage['analysis']['description'] ?? '') }}</p>
                                    </div>

                                    @if (! empty($faqPage['analysis']['items'] ?? []))
                                        <ul class="simple-list mt-10">
                                            @foreach (($faqPage['analysis']['items'] ?? []) as $item)
                                                <li>{{ $item }}</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </div>
                            </div>
                        </section>
                        @break

                    @case('faq_final')
                        <section class="{{ $blockSectionClass }}">
                            <div class="{{ $blockContainerClass }}">
                                <div class="{{ $blockShellClass }}">
                                    <div class="managed-page-block__stack">
                                        <p class="eyebrow">Если вопрос не типовой</p>
                                        <h2 class="{{ $blockTitleSectionClass }}">{{ $block['title'] ?? ($faqPage['final']['title'] ?? '') }}</h2>
                                        <p class="{{ $blockCopyClass }}">{{ $block['description'] ?? ($faqPage['final']['description'] ?? '') }}</p>

                                        <div class="{{ $blockActionsClass }}">
                                            <x-button href="{{ $block['primary_url'] ?? (route('contact').'#lead-start') }}" variant="{{ $blockButtonPreset['primary'] }}" size="sm">
                                                {{ $block['primary_label'] ?? 'Отправить договор' }}
                                            </x-button>
                                            <x-button href="{{ $block['secondary_url'] ?? route('blog.index') }}" variant="{{ $blockButtonPreset['secondary'] }}" size="sm">
                                                {{ $block['secondary_label'] ?? 'Открыть блог' }}
                                            </x-button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </section>
                        @break
                @endswitch
            @endforeach
        </div>
    </section>
@endsection
