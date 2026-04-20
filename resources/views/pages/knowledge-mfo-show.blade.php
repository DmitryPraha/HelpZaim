@extends('layouts.app')

@section('title', ($company['seo_title'] ?? $company['title']).' | HelpZaim')
@section('description', $company['excerpt'])
@section('canonical', route('mfo.show', ['slug' => $company['slug']]))
@section('og_type', 'article')

@push('structured-data')
    <script type="application/ld+json">
        {!! json_encode([
            '@'.'context' => 'https://schema.org',
            '@'.'type' => 'Article',
            'headline' => $company['title'],
            'description' => $company['excerpt'],
            'inLanguage' => 'ru-RU',
            'mainEntityOfPage' => route('mfo.show', ['slug' => $company['slug']]),
            'dateModified' => now()->toDateString(),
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
    <script type="application/ld+json">
        {!! json_encode([
            '@'.'context' => 'https://schema.org',
            '@'.'type' => 'FAQPage',
            'mainEntity' => array_map(
                static fn (array $item): array => [
                    '@'.'type' => 'Question',
                    'name' => $item['question'],
                    'acceptedAnswer' => [
                        '@'.'type' => 'Answer',
                        'text' => $item['answer'],
                    ],
                ],
                $company['faq'] ?? []
            ),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) !!}
    </script>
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
    @endphp

    <section class="section-shell pb-24 pt-10 sm:pb-28 sm:pt-14">
        <div class="page-stream">
            <section class="page-column-wide">
                <div class="max-w-4xl space-y-6">
                    <div class="editorial-meta">
                        <span>{{ $company['type'] ?? 'МФО' }}</span>
                        @if (! empty($company['domain']))
                            <span>{{ $company['domain'] }}</span>
                        @endif
                        <span>{{ $company['updated_at'] }}</span>
                    </div>

                    <h1 class="balance text-[3rem] font-semibold text-ink sm:text-[3.7rem] lg:text-[4.25rem]">
                        {{ $company['title'] }}
                    </h1>

                    <p class="editorial-lead">{{ $company['intro'] }}</p>

                    <div class="flex flex-wrap gap-5">
                        <x-button href="{{ route('check.index') }}" size="sm">Проверить договор</x-button>
                        @if (! empty($company['url']))
                            <x-button href="{{ $company['url'] }}" variant="secondary" size="sm">Официальный сайт</x-button>
                        @endif
                    </div>
                </div>
            </section>

            @if (! empty($company['facts']))
                <section class="section-shell">
                    <div class="page-column-wide">
                        <div class="fact-lines">
                            @foreach ($company['facts'] as $fact)
                                <div class="fact-line">
                                    <span class="fact-label">{{ $fact['label'] }}</span>
                                    <span>{{ $fact['value'] }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </section>
            @endif

            <section class="section-shell">
                <div class="page-column-wide">
                    <article class="editorial-body">
                        @foreach ($company['sections'] as $section)
                            <section>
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

                        @if (! empty($company['article_body_paragraphs']))
                            <section>
                                @foreach ($company['article_body_paragraphs'] as $paragraph)
                                    <p>{{ $paragraph }}</p>
                                @endforeach
                            </section>
                        @endif

                        @if (! empty($company['cases']))
                            <section>
                                <h2>Три типовые ситуации по этой компании</h2>
                                <div class="line-list">
                                    @foreach ($company['cases'] as $case)
                                        <article class="@if (! $loop->first) simple-divider @endif space-y-3">
                                            <h3>{{ $case['title'] }}</h3>
                                            <p>{{ $case['lead'] }}</p>
                                            @if (! empty($case['sections']))
                                                @foreach ($case['sections'] as $caseSection)
                                                    <div class="space-y-2">
                                                        <p class="text-[1.02rem] font-semibold leading-8 text-ink">{{ $caseSection['title'] }}</p>
                                                        @foreach (($caseSection['paragraphs'] ?? []) as $paragraph)
                                                            <p>{{ $paragraph }}</p>
                                                        @endforeach
                                                    </div>
                                                @endforeach
                                            @endif
                                        </article>
                                    @endforeach
                                </div>
                            </section>
                        @endif

                        @if (! empty($company['clusters']))
                            <section>
                                <h2>Что можно открыть дальше по {{ $company['brand_name'] }}</h2>
                                <div class="line-list">
                                    @foreach ($company['clusters'] as $cluster)
                                        <article class="@if (! $loop->first) simple-divider @endif space-y-3">
                                            <p class="eyebrow">{{ $cluster['eyebrow'] }}</p>
                                            <h3>
                                                <a href="{{ route('mfo.cluster.show', ['slug' => $company['slug'], 'cluster' => $cluster['slug']]) }}" class="ring-focus rounded-lg transition hover:text-slate-700">
                                                    {{ $cluster['title'] }}
                                                </a>
                                            </h3>
                                            <p>{{ $cluster['excerpt'] }}</p>
                                        </article>
                                    @endforeach
                                </div>
                            </section>
                        @endif

                        @if (! empty($company['faq']))
                            <section>
                                <h2>Частые вопросы</h2>
                                @include('partials.public-faq-stack', ['items' => $company['faq']])
                            </section>
                        @endif

                        <section>
                            <p class="eyebrow">Если договор уже у вас на руках</p>
                            <p class="editorial-note">По странице можно быстро понять направление. Но окончательный вывод лучше делать уже по самому договору и списаниям.</p>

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
                                <x-button href="{{ route('mfo.index') }}" variant="secondary" size="sm">Назад в каталог</x-button>
                            </div>
                        </section>
                    </article>
                </div>
            </section>
        </div>
    </section>
@endsection
