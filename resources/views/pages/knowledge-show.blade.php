@extends('layouts.app')

@section('title', $article['title'].' | HelpZaim')
@section('description', $article['excerpt'])
@section('robots', ! empty($previewMode) ? 'noindex,nofollow' : 'index,follow,max-image-preview:large')
@section('canonical', route('blog.show', ['slug' => $article['slug']]))
@section('og_type', 'article')

@push('structured-data')
    <script type="application/ld+json">
        {!! json_encode([
            '@'.'context' => 'https://schema.org',
            '@'.'type' => 'Article',
            'headline' => $article['title'],
            'description' => $article['excerpt'],
            'inLanguage' => 'ru-RU',
            'mainEntityOfPage' => route('blog.show', ['slug' => $article['slug']]),
            'datePublished' => $article['machine_date'] ?? '2026-03-19',
            'dateModified' => $article['machine_date'] ?? '2026-03-19',
            'author' => [
                '@'.'type' => 'Organization',
                'name' => 'HelpZaim',
            ],
            'publisher' => [
                '@'.'type' => 'Organization',
                'name' => 'HelpZaim',
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) !!}
    </script>
    @if (! empty($article['faq']))
        <script type="application/ld+json">
            {!! json_encode([
                '@'.'context' => 'https://schema.org',
                '@'.'type' => 'FAQPage',
                'mainEntity' => array_map(static fn (array $faq): array => [
                    '@'.'type' => 'Question',
                    'name' => $faq['question'],
                    'acceptedAnswer' => [
                        '@'.'type' => 'Answer',
                        'text' => $faq['answer'],
                    ],
                ], $article['faq']),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) !!}
        </script>
    @endif
@endpush

@section('content')
    @php
        $contactTelegram = trim((string) config('security.owner.contact_telegram', ''));
        $contactTelegramUrl = $contactTelegram !== ''
            ? (str_starts_with($contactTelegram, 'http') ? $contactTelegram : 'https://t.me/'.ltrim($contactTelegram, '@'))
            : null;
        $quickTestBotTelegram = trim((string) config('security.owner.quick_test_bot_telegram', ''));
        $quickTestBotTelegramUrl = $quickTestBotTelegram !== ''
            ? (str_starts_with($quickTestBotTelegram, 'http') ? $quickTestBotTelegram : 'https://t.me/'.ltrim($quickTestBotTelegram, '@'))
            : null;
        $channelTelegramUrl = trim((string) config('security.owner.channel_telegram_url', ''));
        $channelTelegramUrl = $channelTelegramUrl !== '' ? $channelTelegramUrl : null;
        $isCaseArticle = ($article['format'] ?? null) === 'Кейс возврата';
        $caseHero = is_array($article['case_hero'] ?? null) ? $article['case_hero'] : [];
    @endphp

    <section class="section-shell pb-24 pt-10 sm:pb-28 sm:pt-14">
        <div class="page-stream editorial-page-stream">
            @if (! empty($previewMode))
                <section class="page-column-wide">
                    <div class="rounded-[1.35rem] border border-blue-200/70 bg-blue-50/85 px-5 py-4 text-sm text-slate-700 shadow-card-sm">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="space-y-1">
                                <p class="text-[0.72rem] font-semibold uppercase tracking-[0.18em] text-blue-500">Предпросмотр</p>
                                <p>Эта версия открыта из админки и не индексируется поиском.</p>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                @if (! empty($previewPublicUrl))
                                    <x-button href="{{ $previewPublicUrl }}" variant="secondary" size="sm" target="_blank" rel="noopener noreferrer">Публичная страница</x-button>
                                @endif
                                @if (! empty($previewEditUrl))
                                    <x-button href="{{ $previewEditUrl }}" variant="secondary" size="sm">Вернуться к редактированию</x-button>
                                @endif
                            </div>
                        </div>
                    </div>
                </section>
            @endif

            <section class="editorial-page-column">
                <div class="editorial-shell editorial-hero-shell">
                    <div class="editorial-meta editorial-meta--chips">
                        <span>{{ $article['category'] }}</span>
                        @if (! empty($article['format']))
                            <span>{{ $article['format'] }}</span>
                        @endif
                        <span>{{ $article['updated_at'] }}</span>
                        <span>{{ $article['read_time'] }}</span>
                    </div>

                    <h1 class="balance text-[2.45rem] font-semibold text-ink sm:text-[3rem] lg:text-[3.45rem]">
                        {{ $article['title'] }}
                    </h1>

                    <p class="editorial-lead">{{ $article['intro'] }}</p>
                </div>
            </section>

            @if ($isCaseArticle && $caseHero !== [])
                <section class="editorial-page-column">
                    <div class="editorial-proof-shell editorial-case-hero">
                        <div class="space-y-5">
                            @if (! empty($caseHero['eyebrow']))
                                <p class="eyebrow">{{ $caseHero['eyebrow'] }}</p>
                            @endif

                            @if (! empty($caseHero['title']))
                                <h2 class="editorial-proof-heading">{{ $caseHero['title'] }}</h2>
                            @endif

                            @if (! empty($caseHero['amount']))
                                <div class="money-line">
                                    <span class="money-text">{{ $caseHero['amount'] }}</span>
                                </div>
                            @endif

                            @if (! empty($caseHero['lead']))
                                <p class="editorial-note">{{ $caseHero['lead'] }}</p>
                            @endif

                            @if (! empty($caseHero['facts']))
                                <dl class="editorial-case-meta">
                                    @foreach ($caseHero['facts'] as $fact)
                                        <div class="editorial-case-meta-row">
                                            <dt class="editorial-case-meta-label">{{ $fact['label'] ?? '' }}</dt>
                                            <dd class="editorial-case-meta-value">{{ $fact['value'] ?? '' }}</dd>
                                        </div>
                                    @endforeach
                                </dl>
                            @endif
                        </div>

                        @if (! empty($caseHero['image']))
                            <div class="editorial-case-proof">
                                <a
                                    href="{{ $caseHero['image'] }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="editorial-proof-link editorial-case-proof-link"
                                    aria-label="Открыть скрин по кейсу в полном размере"
                                >
                                    <div class="editorial-proof-frame">
                                        <img
                                            src="{{ $caseHero['image'] }}"
                                            alt="{{ $caseHero['image_alt'] ?? ($caseHero['caption'] ?? 'Скрин по кейсу') }}"
                                            class="editorial-proof-image editorial-case-proof-image"
                                            loading="lazy"
                                        >
                                    </div>
                                </a>

                                @if (! empty($caseHero['caption']))
                                    <p class="editorial-proof-caption">{{ $caseHero['caption'] }}</p>
                                @endif
                            </div>
                        @endif
                    </div>
                </section>
            @endif

            <section class="section-shell">
                <div class="editorial-page-column">
                    <article class="editorial-shell editorial-story-shell editorial-body editorial-article {{ $isCaseArticle ? 'editorial-story-shell--case' : '' }}">
                        @if (! empty($article['case_snapshot']))
                            <section class="editorial-section-card">
                                <p class="eyebrow">{{ $article['case_snapshot']['eyebrow'] ?? 'Что показывает кейс' }}</p>
                                @if (! empty($article['case_snapshot']['title']))
                                    <h2>{{ $article['case_snapshot']['title'] }}</h2>
                                @endif
                                @if (! empty($article['case_snapshot']['items']))
                                    <ul>
                                        @foreach ($article['case_snapshot']['items'] as $item)
                                            <li>{{ $item }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                            </section>
                        @endif

                        @if (! empty($article['proof_gallery']))
                            <section>
                                @if (! empty($article['proof_gallery_heading']))
                                    <h2>{{ $article['proof_gallery_heading'] }}</h2>
                                @else
                                    <h2>Что подтверждают скрины</h2>
                                @endif
                                <div class="editorial-proof-gallery">
                                    @foreach ($article['proof_gallery'] as $proof)
                                        <figure class="editorial-proof-row {{ $isCaseArticle ? 'editorial-proof-row--case' : '' }}">
                                            <div class="editorial-proof-media">
                                                <a
                                                    href="{{ $proof['image'] }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="editorial-proof-link"
                                                    aria-label="Открыть изображение в полном размере"
                                                >
                                                    <img
                                                        src="{{ $proof['image'] }}"
                                                        alt="{{ $proof['alt'] ?? ($proof['caption'] ?? 'Подтверждающий материал по кейсу') }}"
                                                        class="editorial-proof-image"
                                                        loading="lazy"
                                                    >
                                                </a>
                                            </div>
                                            <figcaption class="editorial-proof-note">
                                                @if (! empty($proof['eyebrow']))
                                                    <p class="eyebrow mb-2">{{ $proof['eyebrow'] }}</p>
                                                @endif
                                                @if (! empty($proof['company_name']) || ! empty($proof['refund_date']))
                                                    <p class="mb-2 text-[0.82rem] font-semibold uppercase tracking-[0.14em] text-slate-400">
                                                        {{ $proof['company_name'] ?? '' }}
                                                        @if (! empty($proof['company_name']) && ! empty($proof['refund_date']))
                                                            ·
                                                        @endif
                                                        {{ $proof['refund_date'] ?? '' }}
                                                    </p>
                                                @endif
                                                <div class="editorial-proof-caption">
                                                    <p>{{ $proof['caption'] }}</p>
                                                    <p class="editorial-proof-hint">Нажмите на скрин, чтобы открыть его отдельно.</p>
                                                </div>
                                            </figcaption>
                                        </figure>
                                    @endforeach
                                </div>
                            </section>
                        @endif

                        @if (! empty($article['highlights']))
                            <section class="editorial-section-card">
                                <p class="eyebrow">Коротко</p>
                                <ul>
                                    @foreach ($article['highlights'] as $highlight)
                                        <li>{{ $highlight }}</li>
                                    @endforeach
                                </ul>
                            </section>
                        @endif

                        @foreach ($article['sections'] as $section)
                            <section class="{{ $isCaseArticle ? 'editorial-case-section' : '' }}">
                                <h2>{{ $section['title'] }}</h2>

                                @foreach (($section['paragraphs'] ?? []) as $paragraph)
                                    <p>{{ $paragraph }}</p>
                                @endforeach

                                @if (! empty($section['list']))
                                    <ul>
                                        @foreach ($section['list'] as $item)
                                            <li>{{ $item }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                            </section>
                        @endforeach

                        @if (! empty($article['faq']))
                            <section>
                                <p class="eyebrow">FAQ</p>
                                <h2>Частые вопросы</h2>
                                <div class="space-y-6">
                                    @foreach ($article['faq'] as $faq)
                                        <div class="rounded-[1.4rem] border border-slate-200/80 bg-white/80 p-5 shadow-card-sm">
                                            <h3 class="text-[1.1rem] font-semibold leading-7 text-ink">{{ $faq['question'] }}</h3>
                                            <p class="mt-3">{{ $faq['answer'] }}</p>
                                        </div>
                                    @endforeach
                                </div>
                            </section>
                        @endif

                        @if (($topicHubs ?? []) !== [] || ($relatedCases ?? []) !== [] || ($relatedArticles ?? []) !== [])
                            <section>
                                <p class="eyebrow">По этой теме</p>
                                <h2>Что ещё открыть, если сценарий похож на ваш</h2>

                                @if (($topicHubs ?? []) !== [])
                                    <div class="mt-6 space-y-4">
                                        <p class="text-[1rem] font-semibold leading-7 text-ink">Подборки по теме</p>
                                        <div class="simple-article-grid">
                                            @foreach ($topicHubs as $hub)
                                                <article class="simple-article-card">
                                                    <div class="editorial-meta">
                                                        <span>Подборка по теме</span>
                                                        <span>{{ $hub['count'] }} статей</span>
                                                    </div>

                                                    <h3 class="line-item-title">
                                                        <a href="{{ route('blog.hub.show', ['slug' => $hub['slug']]) }}" class="ring-focus rounded-lg transition hover:text-slate-700">
                                                            {{ $hub['title'] }}
                                                        </a>
                                                    </h3>

                                                    <p class="line-item-copy">{{ $hub['description'] }}</p>

                                                    <a href="{{ route('blog.hub.show', ['slug' => $hub['slug']]) }}" class="ring-focus simple-case-cta-link">Открыть подборку</a>
                                                </article>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif

                                @if (($relatedCases ?? []) !== [])
                                    <div class="mt-10 space-y-4">
                                        <p class="text-[1rem] font-semibold leading-7 text-ink">Похожие кейсы</p>
                                        <div class="simple-article-grid">
                                            @foreach ($relatedCases as $case)
                                                @include('partials.blog-related-case-card', ['case' => $case])
                                            @endforeach
                                        </div>
                                    </div>
                                @endif

                                @if (($relatedArticles ?? []) !== [])
                                    <div class="mt-10 space-y-4">
                                        <p class="text-[1rem] font-semibold leading-7 text-ink">Ещё почитать</p>
                                        <ul class="simple-list">
                                            @foreach ($relatedArticles as $related)
                                                <li>
                                                    <a href="{{ route('blog.show', ['slug' => $related['slug']]) }}" class="ring-focus rounded-lg transition hover:text-ink">
                                                        {{ $related['title'] }}
                                                    </a>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif
                            </section>
                        @endif

                        <section>
                            <p class="eyebrow">Дальше</p>
                            <p class="editorial-note">Если статья совпадает с вашей ситуацией, следующий шаг уже не чтение, а быстрая проверка по документам или короткий тест.</p>

                            <div class="mt-6 space-y-4 rounded-[1.5rem] border border-slate-200/80 bg-white/90 p-5 shadow-card-sm">
                                @if ($quickTestBotTelegramUrl)
                                    <div class="space-y-2">
                                        <p class="text-[0.78rem] font-semibold uppercase tracking-[0.18em] text-slate-400">Быстрый вход</p>
                                        <p class="text-[1rem] leading-7 text-slate-600">
                                            Пройти быстрый тест без загрузки договора:
                                            <a href="{{ $quickTestBotTelegramUrl }}" class="ring-focus font-semibold text-ink transition hover:text-slate-700">{{ $quickTestBotTelegram }}</a>
                                        </p>
                                    </div>
                                @endif

                                @if ($contactTelegramUrl)
                                    <div class="space-y-2">
                                        <p class="text-[0.78rem] font-semibold uppercase tracking-[0.18em] text-slate-400">Если уже есть документы</p>
                                        <p class="text-[1rem] leading-7 text-slate-600">
                                            Напишите мне:
                                            <a href="{{ $contactTelegramUrl }}" class="ring-focus font-semibold text-ink transition hover:text-slate-700">{{ $contactTelegram }}</a>
                                        </p>
                                    </div>
                                @endif

                                @if ($channelTelegramUrl)
                                    <div class="space-y-2">
                                        <p class="text-[0.78rem] font-semibold uppercase tracking-[0.18em] text-slate-400">Канал с разборами</p>
                                        <p class="text-[1rem] leading-7 text-slate-600">
                                            Свежие разборы и полезные посты:
                                            <a href="{{ $channelTelegramUrl }}" class="ring-focus font-semibold text-ink transition hover:text-slate-700">Telegram-канал</a>
                                        </p>
                                    </div>
                                @endif
                            </div>

                            <div class="mt-6 flex flex-wrap gap-5">
                                <x-button href="{{ route('check.index') }}" size="sm">Отправить договор</x-button>
                                @if ($quickTestBotTelegramUrl)
                                    <x-button href="{{ $quickTestBotTelegramUrl }}" variant="secondary" size="sm">Пройти быстрый тест</x-button>
                                @endif
                                @if ($contactTelegramUrl)
                                    <x-button href="{{ $contactTelegramUrl }}" variant="secondary" size="sm">Написать в Telegram</x-button>
                                @endif
                                @if ($channelTelegramUrl)
                                    <x-button href="{{ $channelTelegramUrl }}" variant="secondary" size="sm">Канал в Telegram</x-button>
                                @endif
                            </div>
                        </section>
                    </article>
                </div>
            </section>
        </div>
    </section>
@endsection
