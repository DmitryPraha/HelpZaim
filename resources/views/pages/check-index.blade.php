@extends('layouts.app')

@php
    $pageLayout = $pageLayout ?? [];
    $checkBlocks = array_values(array_filter(
        is_array($pageLayout['blocks'] ?? null) ? $pageLayout['blocks'] : [],
        static fn (array $block): bool => ! empty($block['is_enabled'])
    ));
    $buttonVariantMap = [
        'primary' => ['primary' => 'primary', 'secondary' => 'secondary'],
        'secondary' => ['primary' => 'secondary', 'secondary' => 'tertiary'],
        'ghost' => ['primary' => 'tertiary', 'secondary' => 'tertiary'],
    ];
@endphp

@section('title', $pageLayout['meta_title'] ?? ('Проверка договора | '.config('app.name', 'HelpZaim')))
@section('description', $pageLayout['meta_description'] ?? 'Загрузите договор, полис, выписку или скрины и сразу получите предварительный расчёт суммы к возврату.')
@section('body_class', 'page-home-simple page-check-simple')

@section('content')
    @php
        $contactTelegram = trim((string) config('security.owner.contact_telegram', ''));
        $telegramUrl = $contactTelegram !== ''
            ? (str_starts_with($contactTelegram, 'http') ? $contactTelegram : 'https://t.me/'.ltrim($contactTelegram, '@'))
            : null;
        $quickTestContactBaseUrl = $telegramUrl ?? '';
        $serviceKey = $serviceKey ?? '';
        $serviceBadge = 'Проверка договора';
        $serviceTitle = $serviceTitle ?? 'Сразу покажем сумму возврата';
        $serviceLead = $serviceLead ?? 'Загрузите договор, полис, выписку или скрины. Если документов нет под рукой, начните с короткого теста.';
        $serviceCtaLabel = 'Проверить договор';
        $quickTestDefaultProduct = match ($serviceKey) {
            'credit_insurance' => 'credit',
            'mortgage_insurance' => 'mortgage',
            default => 'mfo',
        };
        $checkBenefits = [
            ['icon' => 'file', 'title' => 'PDF, фото, ZIP', 'copy' => 'можно загрузить один файл или комплект документов'],
            ['icon' => 'time', 'title' => 'Без звонка', 'copy' => 'сначала увидите предварительную сумму возврата'],
            ['icon' => 'bank', 'title' => 'МФО, банки, ипотека', 'copy' => 'страховки, допуслуги и переплаты по договору'],
            ['icon' => 'shield', 'title' => 'Приватно', 'copy' => 'файлы не становятся публичными и используются только для анализа'],
        ];
        $documentSources = [
            'По ипотеке документы часто приходят на e-mail одним архивом: договор, полис, заявление, приложения и чек.',
            'По кредиту документы обычно лежат в приложении банка, интернет-банке или в письмах после оформления.',
            'По МФО файлы чаще всего лежат в личном кабинете: “Документы”, “Мои договоры”, “Займы”, “Услуги”.',
            'Если не знаете, какой файл главный, загружайте всё, что нашли. Даже полиса или выписки часто уже хватает, чтобы начать расчёт.',
        ];
    @endphp

    <div class="refund-template refund-template--simple">
        <section class="section-shell pb-24 pt-10 sm:pb-28 sm:pt-14">
            <div class="page-stream">
                @foreach ($checkBlocks as $block)
                    @php
                        $blockWidth = $block['width'] ?? 'wide';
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
                        $blockStackClass = 'managed-page-block__stack managed-page-block__stack--align-'.$blockAlign;
                        $blockTitleHeroClass = 'managed-page-block__title managed-page-block__title--hero managed-page-block__title--'.$blockTitleSize;
                        $blockTitleSectionClass = 'managed-page-block__title managed-page-block__title--section managed-page-block__title--'.$blockTitleSize;
                    @endphp

                    @switch($block['type'])
                        @case('check_hero')
                            <section class="{{ $blockSectionClass }}" id="upload-start">
                                <div class="{{ $blockContainerClass }}">
                                    <div class="{{ $blockShellClass }}">
                                        <div class="simple-entry-head {{ $blockAlign === 'center' ? 'managed-page-block__head--align-center' : '' }}">
                                            <p class="simple-hero-kicker">{{ $serviceBadge }}</p>
                                            @if (trim((string) $serviceTitle) === 'Сразу покажем сумму возврата')
                                                <h1 class="{{ $blockTitleHeroClass }}">
                                                    <span>Сразу покажем</span>
                                                    <span>сумму возврата</span>
                                                </h1>
                                            @else
                                                <h1 class="{{ $blockTitleHeroClass }}">{{ $block['title'] ?? $serviceTitle }}</h1>
                                            @endif
                                            <p class="{{ $blockCopyClass }}">{{ $block['description'] ?? $serviceLead }}</p>
                                        </div>

                                        <div class="simple-entry-block simple-entry-block--upload">
                                            @include('partials.upload-intake-form', [
                                                'compact' => true,
                                                'hero' => true,
                                                'shellClass' => 'simple-upload-form-shell simple-upload-form-shell--check',
                                                'dropzoneTitle' => 'Загрузите документы',
                                                'dropzoneSelectedTitle' => 'Файлы добавлены',
                                                'dropzoneDescription' => 'Договор, полис, приложение, выписка, чек, скрин списания или ZIP-архив',
                                                'chooseFileLabel' => 'Добавить файлы',
                                                'footerText' => 'После загрузки откроется экран с предварительным расчётом суммы к возврату.',
                                                'submitLabel' => 'Посмотреть сумму',
                                                'loadingLabel' => 'Проверяем документы...',
                                                'documentHint' => 'Файлы хранятся приватно и используются только для анализа договора и подготовки документов.',
                                                'helperIdleText' => 'Добавьте документы и отметьте согласие, чтобы открыть расчёт.',
                                                'helperReadyText' => 'Всё готово. После отправки откроется экран с предварительным расчётом.',
                                                'helperConsentText' => 'Нужно отметить согласие на обработку данных.',
                                                'helperFileText' => 'Добавьте хотя бы один документ по этой истории.',
                                                'helperUploadingText' => 'Документы уже загружаются и отправляются на проверку.',
                                            ])
                                        </div>

                                        <div class="simple-entry-divider" aria-hidden="true">
                                            <span>или</span>
                                        </div>

                                        <div class="simple-entry-block simple-entry-block--test">
                                            @include('partials.public-quick-test', [
                                                'title' => 'Нет документов под рукой?',
                                                'text' => 'Можно начать без загрузки. Ответьте на несколько коротких вопросов и посмотрим, есть ли явное расхождение по сумме.',
                                                'startLabel' => 'Пройти тест',
                                                'submitLabel' => 'Проверить по цифрам',
                                                'contactBaseUrl' => $quickTestContactBaseUrl,
                                                'defaultProduct' => $quickTestDefaultProduct,
                                                'anchorId' => 'quick-test-start',
                                                'compact' => true,
                                                'shellClass' => 'simple-quick-test-shell simple-quick-test-shell--check',
                                                'introLabel' => 'Альтернатива без загрузки',
                                            ])
                                        </div>
                                    </div>
                                </div>
                            </section>
                            @break

                        @case('check_benefits')
                            <section class="{{ $blockSectionClass }}">
                                <div class="{{ $blockContainerClass }}">
                                    <div class="{{ $blockShellClass }}">
                                        <div class="{{ $blockHeadClass }}">
                                            <h2 class="{{ $blockTitleSectionClass }}">{{ $block['title'] ?? 'Почему такой формат удобнее' }}</h2>
                                            <p>{{ $block['description'] ?? 'Один экран для загрузки, быстрый предварительный расчёт и без лишних созвонов на старте.' }}</p>
                                        </div>

                                        <div class="simple-benefits-grid">
                                            @foreach ($checkBenefits as $benefit)
                                                <div class="simple-benefit-card">
                                                    <div class="simple-benefit-icon" aria-hidden="true">
                                                        @switch($benefit['icon'])
                                                            @case('file')
                                                                <svg viewBox="0 0 24 24" fill="none">
                                                                    <path d="M7 4.5H14L18 8.5V19.5H7V4.5Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
                                                                    <path d="M13.5 4.5V9H18" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
                                                                </svg>
                                                                @break
                                                            @case('time')
                                                                <svg viewBox="0 0 24 24" fill="none">
                                                                    <circle cx="12" cy="12" r="7.5" stroke="currentColor" stroke-width="1.8"/>
                                                                    <path d="M12 8V12L14.8 14.2" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                                                                </svg>
                                                                @break
                                                            @case('bank')
                                                                <svg viewBox="0 0 24 24" fill="none">
                                                                    <path d="M4 9L12 5L20 9" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                                                    <path d="M6 10.5V17.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                                                                    <path d="M12 10.5V17.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                                                                    <path d="M18 10.5V17.5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                                                                    <path d="M4 18.5H20" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                                                                </svg>
                                                                @break
                                                            @default
                                                                <svg viewBox="0 0 24 24" fill="none">
                                                                    <path d="M12 4L18 6.5V11.5C18 15.5 15.6 18.7 12 20C8.4 18.7 6 15.5 6 11.5V6.5L12 4Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>
                                                                    <path d="M9.5 12.2L11.2 13.9L14.8 10.3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                                                                </svg>
                                                        @endswitch
                                                    </div>
                                                    <p class="simple-benefit-title">{{ $benefit['title'] }}</p>
                                                    <p class="simple-benefit-copy">{{ $benefit['copy'] }}</p>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </section>
                            @break

                        @case('check_sources')
                            <section class="{{ $blockSectionClass }}">
                                <div class="{{ $blockContainerClass }}">
                                    <div class="{{ $blockShellClass }}">
                                        <div class="{{ $blockHeadClass }}">
                                            <h2 class="{{ $blockTitleSectionClass }}">{{ $block['title'] ?? 'Где искать документы' }}</h2>
                                            <p>{{ $block['description'] ?? 'Если не уверены, какой файл здесь главный, это нормально. Чаще всего документы лежат в этих местах.' }}</p>
                                        </div>

                                        <div class="simple-case-grid simple-case-grid--small">
                                            @foreach ($documentSources as $tip)
                                                <div class="simple-case-card simple-case-card--small simple-case-card--text">
                                                    <h3>Подсказка</h3>
                                                    <p class="simple-case-copy">{{ $tip }}</p>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </section>
                            @break

                        @case('check_final')
                            <section class="{{ $blockSectionClass }}">
                                <div class="{{ $blockContainerClass }}">
                                    <div class="{{ $blockShellClass }}">
                                        <div class="{{ $blockStackClass }}">
                                            <p class="eyebrow">Следующий шаг</p>
                                            <h2 class="{{ $blockTitleSectionClass }}">{{ $block['title'] ?? 'Загрузите документы или начните с короткого теста' }}</h2>
                                            <p class="{{ $blockCopyClass }}">{{ $block['description'] ?? 'Если документов пока нет под рукой, можно начать с короткого сценария без загрузки. Если они уже есть, лучше сразу открыть расчёт.' }}</p>

                                            <div class="{{ $blockActionsClass }}">
                                                <x-button href="{{ $block['primary_url'] ?? '#upload-start' }}" variant="{{ $blockButtonPreset['primary'] }}" size="lg">
                                                    {{ $block['primary_label'] ?? $serviceCtaLabel }}
                                                </x-button>
                                                <x-button href="{{ $block['secondary_url'] ?? '#quick-test-start' }}" variant="{{ $blockButtonPreset['secondary'] }}" size="lg">
                                                    {{ $block['secondary_label'] ?? 'Пройти тест' }}
                                                </x-button>
                                                @if ($telegramUrl)
                                                    <x-button href="{{ $telegramUrl }}" variant="{{ $blockButtonPreset['secondary'] }}" size="lg">Написать в Telegram</x-button>
                                                @endif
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
    </div>
@endsection
