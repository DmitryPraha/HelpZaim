@extends('layouts.app')

@section('title', $hub['title'].' | HelpZaim')
@section('description', $hub['description'])
@section('canonical', route('blog.hub.show', ['slug' => $hub['slug']]))
@section('og_type', 'website')

@push('structured-data')
    <script type="application/ld+json">
        {!! json_encode([
            '@'.'context' => 'https://schema.org',
            '@'.'type' => 'CollectionPage',
            'name' => $hub['title'],
            'description' => $hub['description'],
            'url' => route('blog.hub.show', ['slug' => $hub['slug']]),
            'inLanguage' => 'ru-RU',
            'publisher' => [
                '@type' => 'Organization',
                'name' => 'HelpZaim',
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) !!}
    </script>
@endpush

@section('content')
    <section class="section-shell pb-24 pt-10 sm:pb-28 sm:pt-14">
        <div class="page-stream">
            <section class="page-column-wide">
                <div class="max-w-4xl space-y-7">
                    <p class="eyebrow">Подборка по теме</p>
                    <h1 class="balance text-[3rem] font-semibold text-ink sm:text-[3.7rem] lg:text-[4.3rem]">
                        {{ $hub['title'] }}
                    </h1>
                    <p class="page-lead">{{ $hub['intro'] }}</p>
                    <div class="editorial-meta">
                        <span>{{ $hub['count'] }} статей</span>
                        @if ($relatedCases !== [])
                            <span>{{ count($relatedCases) }} кейса для ориентира</span>
                        @endif
                    </div>
                    <div class="flex flex-wrap gap-5">
                        <x-button href="{{ route('check.index') }}" size="sm">Проверить договор</x-button>
                        <x-button href="{{ route('blog.index') }}" variant="secondary" size="sm">Открыть весь блог</x-button>
                    </div>
                </div>
            </section>

            @if (! empty($topicHubs))
                <section class="section-shell">
                    <div class="page-column-wide">
                        <div class="simple-section-head simple-section-head--article-teasers">
                            <h2>Другие подборки</h2>
                            <p>Если ваш сценарий чуть другой, можно быстро перейти в соседнюю тему и посмотреть похожие документы, продукты и суммы.</p>
                        </div>

                        <div class="simple-article-grid">
                            @foreach (array_slice($topicHubs, 0, 3) as $item)
                                <article class="simple-article-card">
                                    <div class="editorial-meta">
                                        <span>Подборка по теме</span>
                                        <span>{{ $item['count'] }} статей</span>
                                    </div>

                                    <h2 class="line-item-title">
                                        <a href="{{ route('blog.hub.show', ['slug' => $item['slug']]) }}" class="ring-focus rounded-lg transition hover:text-slate-700">
                                            {{ $item['title'] }}
                                        </a>
                                    </h2>

                                    <p class="line-item-copy">{{ $item['description'] }}</p>

                                    <a href="{{ route('blog.hub.show', ['slug' => $item['slug']]) }}" class="ring-focus simple-case-cta-link">Открыть подборку</a>
                                </article>
                            @endforeach
                        </div>
                    </div>
                </section>
            @endif

            @if (! empty($hub['featured_articles']))
                <section class="section-shell">
                    <div class="page-column-wide">
                        <div class="simple-section-head simple-section-head--article-teasers">
                            <h2>С чего начать</h2>
                            <p>Сначала сильные разборы по теме, потом уже узкие страницы под конкретный продукт, страховщика или пакет.</p>
                        </div>

                        <div class="simple-article-grid">
                            @foreach ($hub['featured_articles'] as $article)
                                @include('partials.blog-article-card', [
                                    'article' => $article,
                                    'ctaLabel' => 'Читать статью',
                                ])
                            @endforeach
                        </div>
                    </div>
                </section>
            @endif

            @if ($relatedCases !== [])
                <section class="section-shell">
                    <div class="page-column-wide">
                        <div class="simple-section-head simple-section-head--article-teasers">
                            <h2>Кейсы по этой теме</h2>
                            <p>Это не абстрактные примеры, а реальные возвраты из каталога, которые помогают увидеть, как похожие истории выглядят на практике.</p>
                        </div>

                        <div class="simple-article-grid">
                            @foreach ($relatedCases as $case)
                                @include('partials.blog-related-case-card', ['case' => $case])
                            @endforeach
                        </div>
                    </div>
                </section>
            @endif

            <section class="section-shell">
                <div class="page-column-wide">
                    <div class="simple-section-head simple-section-head--article-list">
                        <h2>Все статьи в этой подборке</h2>
                        <p>Подборка собрана не по общему слову, а по конкретному сценарию: продукт, тип услуги, документы и логика суммы.</p>
                    </div>

                    <div class="line-list">
                        @foreach ($hub['articles'] as $article)
                            @include('partials.blog-article-list-item', [
                                'article' => $article,
                                'divider' => ! $loop->first,
                                'showFormat' => false,
                            ])
                        @endforeach
                    </div>
                </div>
            </section>
        </div>
    </section>
@endsection
