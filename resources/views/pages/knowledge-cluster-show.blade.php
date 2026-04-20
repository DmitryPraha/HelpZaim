@extends('layouts.app')

@section('title', $hub['title'].' | HelpZaim')
@section('description', $hub['description'])
@section('canonical', route('blog.cluster.show', ['cluster' => $hub['slug']]))
@section('og_type', 'website')

@push('structured-data')
    <script type="application/ld+json">
        {!! json_encode([
            '@'.'context' => 'https://schema.org',
            '@'.'type' => 'CollectionPage',
            'name' => $hub['title'],
            'description' => $hub['description'],
            'url' => route('blog.cluster.show', ['cluster' => $hub['slug']]),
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
                        <span>{{ $hub['label'] }}</span>
                        <span>{{ $hub['count'] }} материалов</span>
                    </div>
                    <div class="flex flex-wrap gap-5">
                        <x-button href="{{ route('check.index') }}" size="sm">Проверить договор</x-button>
                        <x-button href="{{ route('blog.index', ['cluster' => $hub['slug']]) }}" variant="secondary" size="sm">Открыть ленту темы</x-button>
                    </div>

                    <div class="simple-filter-row" aria-label="Другие подборки">
                        @foreach ($clusters as $cluster)
                            @if ($cluster['slug'] !== 'all')
                                <a href="{{ route('blog.cluster.show', ['cluster' => $cluster['slug']]) }}" class="ring-focus simple-filter-chip{{ $hub['slug'] === $cluster['slug'] ? ' simple-filter-chip--active' : '' }}">
                                    <span>{{ $cluster['label'] }}</span>
                                    <strong>{{ $cluster['count'] }}</strong>
                                </a>
                            @endif
                        @endforeach
                    </div>
                </div>
            </section>

            @if (! empty($hub['featured_articles']))
                <section class="section-shell">
                    <div class="page-column-wide">
                        <div class="simple-section-head simple-section-head--article-teasers">
                            <h2>С чего начать в этой теме</h2>
                            <p>Сначала пройдитесь по сильным разборам, потом уже спускайтесь в более узкие продуктовые страницы.</p>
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

            <section class="section-shell">
                <div class="page-column-wide">
                    <div class="simple-section-head simple-section-head--article-list">
                        <h2>Все материалы по теме</h2>
                        <p>В этой подборке собраны и общие статьи, и узкие страницы под конкретные продукты, МФО, банки и сервисы.</p>
                    </div>

                    <div class="line-list">
                        @foreach ($hub['articles'] as $article)
                            @include('partials.blog-article-list-item', [
                                'article' => $article,
                                'divider' => ! $loop->first,
                                'showFormat' => true,
                            ])
                        @endforeach
                    </div>
                </div>
            </section>
        </div>
    </section>
@endsection
