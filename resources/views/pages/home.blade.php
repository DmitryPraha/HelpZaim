@extends('layouts.app')

@php
    $pageLayout = $pageLayout ?? [];
    $selectedHomeCases = $selectedHomeCases ?? [];
    $selectedHomeArticles = $selectedHomeArticles ?? [];
    $homeCasesPool = $homeCasesPool ?? $selectedHomeCases;
    $homeArticlesPool = $homeArticlesPool ?? $selectedHomeArticles;
    $homeCasesChunkSize = $homeCasesChunkSize ?? 4;
    $homeArticlesChunkSize = $homeArticlesChunkSize ?? 3;
@endphp

@section('title', $pageLayout['meta_title'] ?? ('Проверка договоров по займам, кредитам и страховкам | '.config('app.name', 'HelpZaim')))
@section('description', $pageLayout['meta_description'] ?? 'Проверка договоров по займам, кредитам, ипотекам и страховкам. Загрузите документы или пройдите быстрый тест, чтобы понять, есть ли переплата.')
@section('body_class', 'page-home-simple')

@section('content')
    @php
        $contactTelegram = trim((string) config('security.owner.contact_telegram', ''));
        $telegramUrl = $contactTelegram !== ''
            ? (str_starts_with($contactTelegram, 'http') ? $contactTelegram : 'https://t.me/'.ltrim($contactTelegram, '@'))
            : route('contact');
        $homeBlocks = is_array($pageLayout['blocks'] ?? null) ? $pageLayout['blocks'] : [];
        $enabledBlocksByType = [];

        foreach ($homeBlocks as $index => $block) {
            if (! is_array($block) || empty($block['is_enabled'])) {
                continue;
            }

            $type = (string) ($block['type'] ?? '');
            if ($type !== '' && ! array_key_exists($type, $enabledBlocksByType)) {
                $enabledBlocksByType[$type] = ['config' => $block, 'index' => $index];
            }
        }

        $casesBlock = $enabledBlocksByType['home_cases']['config'] ?? null;
        $articlesBlock = $enabledBlocksByType['home_articles']['config'] ?? null;
        $finalBlock = $enabledBlocksByType['home_final']['config'] ?? null;
        $visibleCases = array_slice($homeCasesPool !== [] ? $homeCasesPool : $selectedHomeCases, 0, 8);
        $hasMoreCases = count($homeCasesPool) > count($visibleCases);
        $visibleArticles = array_slice($homeArticlesPool !== [] ? $homeArticlesPool : $selectedHomeArticles, 0, 6);
        $hasMoreArticles = count($homeArticlesPool) > count($visibleArticles);
        $quickTestContactBaseUrl = $contactTelegram !== ''
            ? (str_starts_with($contactTelegram, 'http') ? $contactTelegram : 'https://t.me/'.ltrim($contactTelegram, '@'))
            : '';
        $benefits = [
            ['icon' => 'file', 'title' => 'PDF, фото, ZIP', 'copy' => 'можно загрузить комплект'],
            ['icon' => 'time', 'title' => 'Быстро', 'copy' => 'сначала видите сумму'],
            ['icon' => 'bank', 'title' => 'МФО и банки', 'copy' => 'страховки и услуги'],
            ['icon' => 'shield', 'title' => 'Приватно', 'copy' => 'файлы не публичны'],
        ];
    @endphp

    <div class="home-template">
        <section class="home-template-hero">
            <div class="section-shell">
                <div class="home-template-hero-grid">
                    <div class="home-template-copy">
                        <div class="home-template-badge">Займы, кредиты, ипотеки, страховки</div>
                        <h1 class="home-template-title">Должны больше, чем вам пришло? Проверьте, нет ли переплаты.</h1>
                    </div>

                    <div class="home-template-actions">
                        <div class="home-template-upload-head">
                            <h2 class="home-template-upload-heading">Загрузите документы на проверку</h2>
                        </div>

                        <div id="upload" class="home-template-upload-card">
                            @include('partials.upload-intake-form', [
                                'compact' => true,
                                'hero' => true,
                                'shellClass' => 'home-template-upload-shell',
                                'dropzoneTitle' => 'Загрузите договор',
                                'dropzoneSelectedTitle' => 'Файл добавлен',
                                'dropzoneDescription' => 'PDF, фото или ZIP с документами',
                                'chooseFileLabel' => 'Добавить файл',
                                'submitLabel' => 'Проверить договор',
                                'loadingLabel' => 'Проверяем документы...',
                                'documentHint' => 'Файлы используются только для анализа.',
                                'footerText' => 'После загрузки откроется предварительный расчёт.',
                                'helperIdleText' => 'Добавьте файл и отметьте согласие.',
                                'helperReadyText' => 'Можно отправлять документы на проверку.',
                                'helperConsentText' => 'Нужно отметить согласие на обработку данных.',
                                'helperFileText' => 'Добавьте хотя бы один файл.',
                                'helperUploadingText' => 'Документы уже загружаются и отправляются в анализ.',
                            ])
                        </div>

                        <div id="test" class="home-template-test">
                            <div class="home-template-test-divider">или</div>

                            @include('partials.public-quick-test', [
                                'title' => '',
                                'text' => '',
                                'startLabel' => 'Пройти быстрый тест',
                                'submitLabel' => 'Проверить по сумме',
                                'contactBaseUrl' => $quickTestContactBaseUrl,
                                'defaultProduct' => 'mfo',
                                'anchorId' => 'home-quick-test',
                                'compact' => true,
                                'shellClass' => 'home-template-test-shell',
                                'introLabel' => '',
                            ])

                            <div class="home-template-telegram-link">
                                <a href="{{ $telegramUrl }}">Написать мне в Telegram</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="home-template-benefits">
            <div class="section-shell">
                <div class="home-template-benefits-grid">
                    @foreach ($benefits as $benefit)
                        <article class="home-template-benefit-card">
                            <div class="home-template-benefit-icon" aria-hidden="true">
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
                            <div class="home-template-benefit-copy">
                                <p class="home-template-benefit-title">{{ $benefit['title'] }}</p>
                                <p class="home-template-benefit-text">{{ $benefit['copy'] }}</p>
                            </div>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>

        @if ($visibleCases !== [])
            <section id="cases" class="home-template-cases">
                <div class="section-shell">
                    <div class="home-template-section-head">
                        <p>Кейсы</p>
                        <h2>{{ $casesBlock['title'] ?? 'Уже находили переплату' }}</h2>
                        <p class="home-template-section-copy">{{ $casesBlock['description'] ?? 'Ниже — реальные суммы, которые удавалось находить по займам, кредитам, страховкам и дополнительным услугам.' }}</p>
                    </div>

                    <div id="home-cases-grid" class="simple-showcase-grid simple-showcase-grid--cases" data-home-section-grid="cases">
                        @include('pages.home._case-cards', ['cases' => $visibleCases])
                    </div>

                    @if ($hasMoreCases)
                        <div class="simple-load-more">
                            <button
                                type="button"
                                class="simple-load-more-button"
                                data-home-load-more
                                data-section="cases"
                                data-url="{{ route('home.more', ['section' => 'cases']) }}"
                                data-offset="{{ count($visibleCases) }}"
                                data-limit="{{ $homeCasesChunkSize }}"
                                data-target="home-cases-grid"
                                data-default-label="Показать ещё кейсы"
                            >
                                Показать ещё кейсы
                            </button>
                        </div>
                    @endif
                </div>
            </section>
        @endif

        @if ($visibleArticles !== [])
            <section class="home-template-articles">
                <div class="section-shell">
                    <div class="home-template-section-head">
                        <p>Статьи</p>
                        <h2>{{ $articlesBlock['title'] ?? 'Статьи' }}</h2>
                        <p class="home-template-section-copy">{{ $articlesBlock['description'] ?? 'Короткие разборы по МФО, страховкам, лицензиям и дополнительным услугам.' }}</p>
                    </div>

                    <div id="home-articles-grid" class="simple-article-grid" data-home-section-grid="articles">
                        @include('pages.home._article-cards', ['articles' => $visibleArticles])
                    </div>

                    @if ($hasMoreArticles)
                        <div class="simple-load-more">
                            <button
                                type="button"
                                class="simple-load-more-button"
                                data-home-load-more
                                data-section="articles"
                                data-url="{{ route('home.more', ['section' => 'articles']) }}"
                                data-offset="{{ count($visibleArticles) }}"
                                data-limit="{{ $homeArticlesChunkSize }}"
                                data-target="home-articles-grid"
                                data-default-label="Показать ещё статьи"
                            >
                                Показать ещё статьи
                            </button>
                        </div>
                    @endif
                </div>
            </section>
        @endif

        <section id="contact" class="home-template-contact">
            <div class="section-shell">
                <div class="home-template-contact-card">
                    <h2>{{ $finalBlock['title'] ?? 'Не хотите загружать документ?' }}</h2>
                    <p>{{ $finalBlock['description'] ?? 'Напишите мне в Telegram. Посмотрю по вашей ситуации и скажу, есть ли смысл проверять договор.' }}</p>
                    <div class="home-template-contact-actions">
                        @if (! empty($finalBlock['primary_label'] ?? null))
                            <a href="{{ $finalBlock['primary_url'] ?? route('check.index') }}" class="home-template-contact-button home-template-contact-button--primary">{{ $finalBlock['primary_label'] }}</a>
                        @endif

                        <a href="{{ $finalBlock['secondary_url'] ?? $telegramUrl }}" class="home-template-contact-button home-template-contact-button--secondary">{{ $finalBlock['secondary_label'] ?? 'Написать в Telegram' }}</a>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection
