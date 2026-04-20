@extends('layouts.app')

@php
    $pageLayout = $pageLayout ?? [];
    $caseBlocks = array_values(array_filter(
        is_array($pageLayout['blocks'] ?? null) ? $pageLayout['blocks'] : [],
        static fn (array $block): bool => ! empty($block['is_enabled'])
    ));
    $buttonVariantMap = [
        'primary' => ['primary' => 'primary', 'secondary' => 'secondary'],
        'secondary' => ['primary' => 'secondary', 'secondary' => 'tertiary'],
        'ghost' => ['primary' => 'tertiary', 'secondary' => 'tertiary'],
    ];
    $curatedArticleBlocks = $curatedArticleBlocks ?? [];
    $curatedCaseBlocks = $curatedCaseBlocks ?? [];
@endphp

@section('title', $pageLayout['meta_title'] ?? ('Кейсы возврата денег по займам, страховкам и дополнительным услугам | '.config('app.name', 'HelpZaim')))
@section('description', $pageLayout['meta_description'] ?? 'Кейсы возврата денег по МФО, кредитам и ипотеке: суммы, важные детали в документах и итог по каждому договору.')
@section('body_class', 'page-cases-simple')

@section('content')
    @php
        $contactTelegram = trim((string) config('security.owner.contact_telegram', ''));
        $telegramUrl = $contactTelegram !== ''
            ? 'https://t.me/'.ltrim($contactTelegram, '@')
            : null;
        $channelTelegramUrl = trim((string) config('security.owner.channel_telegram_url', ''));
        $checkUrl = route('check.index');
        $featuredHeroCases = array_slice($featuredCases, 0, 3);
        $featuredBlockIndex = null;

        foreach ($caseBlocks as $index => $candidateBlock) {
            if (($candidateBlock['type'] ?? null) === 'cases_featured') {
                $featuredBlockIndex = $index;
                break;
            }
        }

        if ($featuredBlockIndex !== null && ! empty($curatedCaseBlocks[$featuredBlockIndex])) {
            $featuredHeroCases = $curatedCaseBlocks[$featuredBlockIndex];
        }

        $featuredSlugs = array_map(static fn (array $case): string => (string) ($case['slug'] ?? ''), $featuredHeroCases);
        $catalogCases = array_values(array_filter(
            $cases,
            static fn (array $case): bool => ! in_array((string) ($case['slug'] ?? ''), $featuredSlugs, true)
        ));
        $largestRefund = null;

        foreach ($cases as $case) {
            $amount = null;

            if (isset($case['amount_refunded']) && is_numeric($case['amount_refunded'])) {
                $amount = (float) $case['amount_refunded'];
            } elseif (isset($case['amount_disputed']) && is_numeric($case['amount_disputed'])) {
                $amount = (float) $case['amount_disputed'];
            }

            if ($amount !== null && ($largestRefund === null || $amount > $largestRefund)) {
                $largestRefund = $amount;
            }
        }

        $largestRefundLabel = $largestRefund !== null
            ? number_format($largestRefund, 0, ',', ' ').' ₽'
            : null;
        $processSteps = [
            [
                'step' => '01',
                'title' => 'Смотрите похожий кейс',
                'copy' => 'По сумме, тому, что видно в договоре, и тому, как сервис или страховка были оформлены.',
            ],
            [
                'step' => '02',
                'title' => 'Сверяете со своей ситуацией',
                'copy' => 'Если логика совпадает, уже понятно, где именно искать услугу или спорную сумму.',
            ],
            [
                'step' => '03',
                'title' => 'Показываете свой договор',
                'copy' => 'После загрузки документов открывается предварительный расчёт и следующий шаг по кейсу.',
            ],
        ];
        $caseBenefits = [
            [
                'title' => 'Что нашли в документах',
                'copy' => 'Сразу видно, где лежала страховка, подписка, пакет услуг или спорное списание.',
                'icon' => 'document',
            ],
            [
                'title' => 'Сколько вернули',
                'copy' => 'У каждой истории есть конкретный итог, а не абстрактный диапазон.',
                'icon' => 'shield',
            ],
            [
                'title' => 'За какой срок',
                'copy' => 'Все кейсы в каталоге укладываются в быстрый цикл: от 1 до 14 дней.',
                'icon' => 'time',
            ],
            [
                'title' => 'МФО, банки, ипотека',
                'copy' => 'Каталог собран не только под микрозаймы, поэтому можно найти похожую историю шире.',
                'icon' => 'bank',
            ],
        ];
    @endphp

    <div class="refund-template refund-template--simple">
        <section class="section-shell pb-24 pt-10 sm:pb-28 sm:pt-14">
            <div class="page-stream">
                @foreach ($caseBlocks as $block)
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
                        @case('cases_hero')
                            @php
                                $secondaryCasesUrl = $telegramUrl ?? ($channelTelegramUrl !== '' ? $channelTelegramUrl : null);
                                $secondaryCasesLabel = $telegramUrl ? ($block['secondary_label'] ?? 'Написать в Telegram') : 'Канал в Telegram';
                            @endphp
                            <section class="{{ $blockSectionClass }}">
                                <div class="{{ $blockContainerClass }}">
                                    <div class="{{ $blockShellClass }}">
                                        <div class="cases-index-hero-card">
                                            <div class="cases-index-hero-copy">
                                                <p class="eyebrow">{{ $pageLayout['page_title'] ?? 'Кейсы возврата' }}</p>
                                                <h1 class="cases-index-hero-title">{{ $block['title'] ?? 'Показываем, что реально удаётся вернуть' }}</h1>
                                                <p class="cases-index-hero-text">{{ $block['description'] ?? 'Смотрите реальные истории по МФО, кредитам, ипотеке и дополнительным услугам: какая сумма вернулась, на чём держался спор и что именно оказалось важным в документах.' }}</p>

                                                <div class="cases-index-hero-actions">
                                                    <x-button href="{{ $block['primary_url'] ?? $checkUrl }}" variant="{{ $blockButtonPreset['primary'] }}" size="lg">
                                                        {{ $block['primary_label'] ?? 'Проверить договор' }}
                                                    </x-button>

                                                    @if ($secondaryCasesUrl)
                                                        <x-button href="{{ $secondaryCasesUrl }}" variant="{{ $blockButtonPreset['secondary'] }}" size="lg">
                                                            {{ $secondaryCasesLabel }}
                                                        </x-button>
                                                    @endif
                                                </div>
                                            </div>

                                            <aside class="cases-index-hero-summary" aria-label="Ключевые показатели каталога кейсов">
                                                <div class="cases-index-summary-card">
                                                    <span class="cases-index-summary-label">Людям уже вернули</span>
                                                    <span class="cases-index-summary-value">10 739</span>
                                                    <p>Истории собраны по реальным договорам, страховкам, пакетам услуг и подпискам.</p>
                                                </div>

                                                <div class="cases-index-summary-card cases-index-summary-card--accent">
                                                    <span class="cases-index-summary-label">Самый крупный возврат</span>
                                                    <span class="cases-index-summary-value">{{ $largestRefundLabel ?? 'по кейсу' }}</span>
                                                    <p>Каталог показывает не обещания, а фактический итог по похожим ситуациям.</p>
                                                </div>

                                                <div class="cases-index-summary-card">
                                                    <span class="cases-index-summary-label">Обычный срок</span>
                                                    <span class="cases-index-summary-value">1–14 дней</span>
                                                    <p>По кейсам видно, когда спор решается быстро и где нужно смотреть документы внимательнее.</p>
                                                </div>
                                            </aside>
                                        </div>
                                    </div>
                                </div>
                            </section>
                            @break

                        @case('cases_featured')
                            @php
                                $caseFeatureItems = $curatedCaseBlocks[$loop->index] ?? $featuredHeroCases;
                                $caseFeatureItems = ! empty($block['limit']) ? array_slice($caseFeatureItems, 0, (int) $block['limit']) : $caseFeatureItems;
                            @endphp
                            @if ($caseFeatureItems !== [])
                                <section class="{{ $blockSectionClass }}">
                                    <div class="{{ $blockContainerClass }}">
                                        <div class="{{ $blockShellClass }}">
                                            <div class="{{ $blockHeadClass }}">
                                                <h2 class="{{ $blockTitleSectionClass }}">{{ $block['title'] ?? 'Показательные кейсы' }}</h2>
                                                <p>{{ $block['description'] ?? 'Начните с историй, где сумма и логика возврата читаются особенно ясно: видно, что именно нашли в документах, и какой получился итог.' }}</p>
                                            </div>

                                            <div class="cases-index-grid cases-index-grid--featured">
                                                @foreach ($caseFeatureItems as $case)
                                                    <article class="cases-index-card cases-index-card--featured {{ $loop->first ? 'cases-index-card--accent' : '' }} {{ count($caseFeatureItems) % 2 === 1 && $loop->last ? 'cases-index-card--span-2' : '' }}">
                                                        <div class="cases-index-card-top">
                                                            <span class="tag">{{ $case['eyebrow'] }}</span>

                                                            @if (! empty($case['timeline_label']))
                                                                <span class="cases-index-time-chip">{{ $case['timeline_label'] }}</span>
                                                            @endif
                                                        </div>

                                                        <div class="cases-index-card-amount">{{ $case['amount_refunded_label'] ?? $case['amount_disputed_label'] }}</div>

                                                        <div class="cases-index-card-body">
                                                            <h3>
                                                                <a href="{{ $case['url'] }}" class="ring-focus simple-case-link">{{ $case['title'] }}</a>
                                                            </h3>
                                                            <p>{{ $case['result'] }}</p>
                                                        </div>

                                                        <div class="cases-index-card-footer">
                                                            @if (! empty($case['marker']))
                                                                <div class="cases-index-insight">
                                                                    <span class="cases-index-insight-label">Что нашли</span>
                                                                    <span class="cases-index-insight-value">{{ $case['marker'] }}</span>
                                                                </div>
                                                            @endif

                                                            @if (! empty($case['extra_fee_label']))
                                                                <span class="cases-index-inline-fact">Стоимость работы {{ $case['extra_fee_label'] }}</span>
                                                            @endif
                                                        </div>

                                                        <a href="{{ $case['url'] }}" class="ring-focus cases-index-card-cta">Открыть кейс</a>
                                                    </article>
                                                @endforeach
                                            </div>
                                        </div>
                                    </div>
                                </section>
                            @endif
                            @break

                        @case('cases_benefits')
                            <section class="{{ $blockSectionClass }}">
                                <div class="{{ $blockContainerClass }}">
                                    <div class="{{ $blockShellClass }}">
                                        <div class="{{ $blockHeadClass }}">
                                            <h2 class="{{ $blockTitleSectionClass }}">{{ $block['title'] ?? 'Что видно по кейсам' }}</h2>
                                            <p>{{ $block['description'] ?? 'Важные ориентиры, которые помогают быстро понять, как читать похожую историю и где искать спорную сумму.' }}</p>
                                        </div>

                                        <div class="simple-benefits-grid">
                                            @foreach ($caseBenefits as $benefit)
                                                <div class="simple-benefit-card">
                                                    <div class="simple-benefit-icon" aria-hidden="true">
                                                        @switch($benefit['icon'])
                                                            @case('document')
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

                        @case('cases_catalog')
                            @php
                                $caseCatalogItems = $curatedCaseBlocks[$loop->index] ?? $catalogCases;
                                $caseCatalogItems = ! empty($block['limit']) ? array_slice($caseCatalogItems, 0, (int) $block['limit']) : $caseCatalogItems;
                            @endphp
                            <section class="{{ $blockSectionClass }}">
                                <div class="{{ $blockContainerClass }}">
                                    <div class="{{ $blockShellClass }}">
                                        <div class="{{ $blockHeadClass }}">
                                            <h2 class="{{ $blockTitleSectionClass }}">{{ $block['title'] ?? 'Все кейсы' }}</h2>
                                            <p>{{ $block['description'] ?? 'Остальные истории собраны в одном каталоге: крупная сумма, короткое объяснение, главная деталь в документах и ссылка на полный разбор.' }}</p>
                                        </div>

                                        <div class="cases-index-grid cases-index-grid--catalog">
                                            @foreach ($caseCatalogItems as $case)
                                                <article class="cases-index-card cases-index-card--catalog">
                                                    <div class="cases-index-card-top">
                                                        <span class="tag">{{ $case['eyebrow'] }}</span>

                                                        @if (! empty($case['timeline_label']))
                                                            <span class="cases-index-time-chip">{{ $case['timeline_label'] }}</span>
                                                        @endif
                                                    </div>

                                                    <div class="cases-index-card-amount">{{ $case['amount_refunded_label'] ?? $case['amount_disputed_label'] }}</div>

                                                    <div class="cases-index-card-body">
                                                        <h3>
                                                            <a href="{{ $case['url'] }}" class="ring-focus simple-case-link">{{ $case['title'] }}</a>
                                                        </h3>
                                                        <p>{{ $case['result'] }}</p>
                                                    </div>

                                                    <div class="cases-index-card-footer">
                                                        @if (! empty($case['marker']))
                                                            <div class="cases-index-insight">
                                                                <span class="cases-index-insight-label">Что нашли</span>
                                                                <span class="cases-index-insight-value">{{ $case['marker'] }}</span>
                                                            </div>
                                                        @endif

                                                        @if (! empty($case['net_result_label']))
                                                            <span class="cases-index-inline-fact">Осталось клиенту +{{ $case['net_result_label'] }}</span>
                                                        @endif
                                                    </div>

                                                    <a href="{{ $case['url'] }}" class="ring-focus cases-index-card-cta">Открыть кейс</a>
                                                </article>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </section>
                            @break

                        @case('cases_process')
                            <section class="{{ $blockSectionClass }}">
                                <div class="{{ $blockContainerClass }}">
                                    <div class="{{ $blockShellClass }}">
                                        <div class="{{ $blockHeadClass }}">
                                            <h2 class="{{ $blockTitleSectionClass }}">{{ $block['title'] ?? 'Как использовать кейсы с пользой' }}</h2>
                                            <p>{{ $block['description'] ?? 'Каталог работает как ориентир: сначала смотрите похожую историю, потом уже решаете, стоит ли сразу загружать свои документы.' }}</p>
                                        </div>

                                        <div class="simple-process-grid">
                                            @foreach ($processSteps as $step)
                                                <article class="simple-process-card">
                                                    <div class="simple-process-step">{{ $step['step'] }}</div>
                                                    <h3>{{ $step['title'] }}</h3>
                                                    <p>{{ $step['copy'] }}</p>
                                                </article>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </section>
                            @break

                        @case('cases_articles')
                            @php
                                $caseArticleItems = $curatedArticleBlocks[$loop->index] ?? $featuredArticles;
                                $caseArticleItems = ! empty($block['limit']) ? array_slice($caseArticleItems, 0, (int) $block['limit']) : $caseArticleItems;
                            @endphp
                            @if ($caseArticleItems !== [])
                                <section class="{{ $blockSectionClass }}">
                                    <div class="{{ $blockContainerClass }}">
                                        <div class="{{ $blockShellClass }}">
                                            <div class="{{ $blockHeadClass }}">
                                                <h2 class="{{ $blockTitleSectionClass }}">{{ $block['title'] ?? 'Разборы, которые помогают читать кейсы точнее' }}</h2>
                                                <p>{{ $block['description'] ?? 'Если хотите понять не только сумму, но и логику возврата, сначала пройдитесь по этим статьям.' }}</p>
                                            </div>

                                            <div class="simple-article-grid">
                                                @foreach ($caseArticleItems as $article)
                                                    @include('partials.blog-article-card', [
                                                        'article' => $article,
                                                        'ctaLabel' => 'Открыть разбор',
                                                    ])
                                                @endforeach
                                            </div>
                                        </div>
                                    </div>
                                </section>
                            @endif
                            @break

                        @case('cases_final')
                            @php
                                $finalSecondaryUrl = $telegramUrl ?? ($channelTelegramUrl !== '' ? $channelTelegramUrl : null);
                                $finalSecondaryLabel = $telegramUrl ? ($block['secondary_label'] ?? 'Написать в Telegram') : 'Канал в Telegram';
                            @endphp
                            <section class="{{ $blockSectionClass }}">
                                <div class="{{ $blockContainerClass }}">
                                    <div class="{{ $blockShellClass }}">
                                        <div class="cases-index-final-card">
                                            <div class="cases-index-final-copy">
                                                <p class="eyebrow">Следующий шаг</p>
                                                <h2 class="{{ $blockTitleSectionClass }}">{{ $block['title'] ?? 'Если кейс похожий, лучше сразу проверить свой договор' }}</h2>
                                                <p>{{ $block['description'] ?? 'Кейсы дают ориентир, но точная сумма всегда зависит от ваших документов. Если договор уже под рукой, можно сразу открыть предварительный расчёт.' }}</p>
                                            </div>

                                            <div class="cases-index-final-actions">
                                                <x-button href="{{ $block['primary_url'] ?? $checkUrl }}" variant="{{ $blockButtonPreset['primary'] }}" size="lg">
                                                    {{ $block['primary_label'] ?? 'Проверить договор' }}
                                                </x-button>

                                                @if ($finalSecondaryUrl)
                                                    <x-button href="{{ $finalSecondaryUrl }}" variant="{{ $blockButtonPreset['secondary'] }}" size="lg">
                                                        {{ $finalSecondaryLabel }}
                                                    </x-button>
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
