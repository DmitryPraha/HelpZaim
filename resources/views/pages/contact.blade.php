@extends('layouts.app')

@php
    $pageLayout = $pageLayout ?? [];
    $contactBlocks = array_values(array_filter(
        is_array($pageLayout['blocks'] ?? null) ? $pageLayout['blocks'] : [],
        static fn (array $block): bool => ! empty($block['is_enabled'])
    ));
    $buttonVariantMap = [
        'primary' => ['primary' => 'primary', 'secondary' => 'secondary'],
        'secondary' => ['primary' => 'secondary', 'secondary' => 'tertiary'],
        'ghost' => ['primary' => 'tertiary', 'secondary' => 'tertiary'],
    ];
@endphp

@section('title', $pageLayout['meta_title'] ?? ($contactPage['meta']['title'] ?? 'Контакты | HelpZaim'))
@section('description', $pageLayout['meta_description'] ?? ($contactPage['meta']['description'] ?? ''))

@section('content')
    @php
        $email = $contactPage['contacts']['email'] ?? null;
        $telegram = $contactPage['contacts']['telegram'] ?? null;
        $telegramUrl = $contactPage['contacts']['telegram_url'] ?? null;
    @endphp

    <section class="section-shell pb-24 pt-10 sm:pb-28 sm:pt-14">
        <div class="page-stream">
            @foreach ($contactBlocks as $block)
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
                    @case('contact_hero')
                        <section class="{{ $blockSectionClass }}">
                            <div class="{{ $blockContainerClass }}">
                                <div class="{{ $blockShellClass }}">
                                    <div class="managed-page-block__stack">
                                        <p class="eyebrow">{{ $pageLayout['page_title'] ?? ($contactPage['hero']['eyebrow'] ?? 'Контакты и предварительная проверка') }}</p>
                                        <h1 class="{{ $blockTitleHeroClass }}">{{ $block['title'] ?? ($contactPage['hero']['title'] ?? '') }}</h1>
                                        <p class="{{ $blockCopyClass }}">{{ $block['description'] ?? ($contactPage['hero']['description'] ?? '') }}</p>

                                        @if (! empty($contactPage['checklist'] ?? []))
                                            <ul class="simple-list max-w-3xl">
                                                @foreach (($contactPage['checklist'] ?? []) as $item)
                                                    <li>{{ $item }}</li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </section>
                        @break

                    @case('contact_channels')
                        <section class="{{ $blockSectionClass }}">
                            <div class="{{ $blockContainerClass }}">
                                <div class="{{ $blockShellClass }}">
                                    <div class="{{ $blockHeadClass }}">
                                        <p class="eyebrow">Куда писать</p>
                                        <h2 class="{{ $blockTitleSectionClass }}">{{ $block['title'] ?? 'Можно начать с одного сообщения' }}</h2>
                                        @if (! empty($block['description']))
                                            <p>{{ $block['description'] }}</p>
                                        @endif
                                    </div>

                                    <div class="fact-lines mt-10">
                                        @if ($email)
                                            <div class="fact-line">
                                                <span class="fact-label">E-mail</span>
                                                <span>{{ $email }}</span>
                                            </div>
                                        @endif
                                        @if ($telegram)
                                            <div class="fact-line">
                                                <span class="fact-label">Telegram</span>
                                                <a href="{{ $telegramUrl }}" class="ring-focus transition hover:text-ink">{{ $telegram }}</a>
                                            </div>
                                        @endif
                                    </div>

                                    <div class="mt-8 {{ $blockActionsClass }}">
                                        @if ($telegramUrl)
                                            <x-button href="{{ $telegramUrl }}" variant="{{ $blockButtonPreset['primary'] }}" size="sm">Написать в Telegram</x-button>
                                        @elseif ($email)
                                            <x-button href="mailto:{{ $email }}" variant="{{ $blockButtonPreset['primary'] }}" size="sm">Отправить документы</x-button>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </section>
                        @break

                    @case('contact_form')
                        <section class="{{ $blockSectionClass }}">
                            <div class="{{ $blockContainerClass }}">
                                <div class="{{ $blockShellClass }}">
                                    @include('partials.public-qualification-form', [
                                        'id' => 'lead-start',
                                        'title' => $block['title'] ?? 'Оставьте заявку и приложите документы, если они уже под рукой',
                                        'description' => $block['description'] ?? 'Если сумма пока непонятна, это нормально. Для микрозаймов и страховых продуктов её часто удаётся определить только после просмотра договора и списаний.',
                                        'submitLabel' => 'Отправить документы на проверку',
                                        'serviceOptions' => $serviceOptions ?? [],
                                        'sourcePage' => url()->current(),
                                        'showBlogLink' => false,
                                    ])
                                </div>
                            </div>
                        </section>
                        @break

                    @case('contact_pricing')
                        <section class="{{ $blockSectionClass }}">
                            <div class="{{ $blockContainerClass }}">
                                <div class="{{ $blockShellClass }}">
                                    <div class="{{ $blockHeadClass }}">
                                        <p class="eyebrow">По деньгам</p>
                                        <h2 class="{{ $blockTitleSectionClass }}">{{ $block['title'] ?? ($contactPage['pricing']['title'] ?? '') }}</h2>
                                        <p>{{ $block['description'] ?? ($contactPage['pricing']['description'] ?? '') }}</p>
                                    </div>

                                    @if (! empty($contactPage['pricing']['items'] ?? []))
                                        <ul class="simple-list mt-10">
                                            @foreach (($contactPage['pricing']['items'] ?? []) as $item)
                                                <li>{{ $item }}</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </div>
                            </div>
                        </section>
                        @break

                    @case('contact_process')
                        <section class="{{ $blockSectionClass }}">
                            <div class="{{ $blockContainerClass }}">
                                <div class="{{ $blockShellClass }}">
                                    <div class="{{ $blockHeadClass }}">
                                        <p class="eyebrow">Как это происходит</p>
                                        <h2 class="{{ $blockTitleSectionClass }}">{{ $block['title'] ?? 'Путь начинается не с оплаты, а с понимания, что у вас в документах' }}</h2>
                                        <p>{{ $block['description'] ?? 'Сначала документы и оценка, потом уже понятный формат помощи по вашему кейсу.' }}</p>
                                    </div>

                                    <div class="mt-10">
                                        @include('partials.public-process-grid', ['steps' => $contactPage['steps'] ?? []])
                                    </div>
                                </div>
                            </div>
                        </section>
                        @break

                    @case('contact_final')
                        <section class="{{ $blockSectionClass }}">
                            <div class="{{ $blockContainerClass }}">
                                <div class="{{ $blockShellClass }}">
                                    <div class="managed-page-block__stack">
                                        <p class="eyebrow">Финал</p>
                                        <h2 class="{{ $blockTitleSectionClass }}">{{ $block['title'] ?? ($contactPage['final']['title'] ?? '') }}</h2>
                                        <p class="{{ $blockCopyClass }}">{{ $block['description'] ?? ($contactPage['final']['description'] ?? '') }}</p>

                                        <div class="{{ $blockActionsClass }}">
                                            @if ($telegramUrl)
                                                <x-button href="{{ $block['primary_url'] ?? $telegramUrl }}" variant="{{ $blockButtonPreset['primary'] }}" size="sm">
                                                    {{ $block['primary_label'] ?? 'Написать в Telegram' }}
                                                </x-button>
                                            @elseif ($email)
                                                <x-button href="mailto:{{ $email }}" variant="{{ $blockButtonPreset['primary'] }}" size="sm">
                                                    {{ $block['primary_label'] ?? 'Написать и отправить документы' }}
                                                </x-button>
                                            @endif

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
