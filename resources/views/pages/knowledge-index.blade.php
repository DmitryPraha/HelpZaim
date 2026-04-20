@extends('layouts.app')

@php
    $pageLayout = $pageLayout ?? [];
    $blogBlocks = array_values(array_filter(
        is_array($pageLayout['blocks'] ?? null) ? $pageLayout['blocks'] : [],
        static fn (array $block): bool => ! empty($block['is_enabled'])
    ));
    $buttonVariantMap = [
        'primary' => ['primary' => 'primary', 'secondary' => 'secondary'],
        'secondary' => ['primary' => 'secondary', 'secondary' => 'tertiary'],
        'ghost' => ['primary' => 'tertiary', 'secondary' => 'tertiary'],
    ];
    $curatedArticleBlocks = $curatedArticleBlocks ?? [];
    $casePreviewFacts = static function (array $article, int $limit = 2): array {
        $caseHero = is_array($article['case_hero'] ?? null) ? $article['case_hero'] : [];
        $facts = [];

        foreach (($caseHero['facts'] ?? []) as $fact) {
            $label = trim((string) ($fact['label'] ?? ''));
            $value = trim((string) ($fact['value'] ?? ''));

            if ($label === '' || $value === '') {
                continue;
            }

            $facts[] = [
                'label' => $label,
                'value' => $value,
            ];

            if (count($facts) >= $limit) {
                break;
            }
        }

        return $facts;
    };
@endphp

@section('title', $pageLayout['meta_title'] ?? 'Блог | HelpZaim')
@section('description', $pageLayout['meta_description'] ?? 'Практические статьи по займам, оплате по реквизитам и возврату навязанных услуг.')
@section('canonical', route('blog.index'))
@section('og_type', 'website')

@push('structured-data')
    <script type="application/ld+json">
        {!! json_encode([
            '@'.'context' => 'https://schema.org',
            '@'.'type' => 'CollectionPage',
            'name' => $pageLayout['page_title'] ?? 'Блог HelpZaim',
            'description' => $pageLayout['meta_description'] ?? 'Практические статьи по займам, оплате по реквизитам и возврату навязанных услуг.',
            'url' => route('blog.index'),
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
            @foreach ($blogBlocks as $block)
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
                    $blockFilterClass = 'simple-filter-row managed-page-block__filters managed-page-block__filters--align-'.$blockAlign;
                    $blockStackClass = 'managed-page-block__stack managed-page-block__stack--align-'.$blockAlign;
                    $blockTitleHeroClass = 'balance managed-page-block__title managed-page-block__title--hero managed-page-block__title--'.$blockTitleSize;
                    $blockTitleSectionClass = 'managed-page-block__title managed-page-block__title--section managed-page-block__title--'.$blockTitleSize;
                @endphp
                @switch($block['type'])
                    @case('hero')
                        <section class="{{ $blockSectionClass }}">
                            <div class="{{ $blockContainerClass }}">
                                <div class="{{ $blockShellClass }}">
                                    <div class="{{ $blockStackClass }}">
                                        <p class="eyebrow">{{ $pageLayout['page_title'] ?? 'Блог' }}</p>
                                        <h1 class="{{ $blockTitleHeroClass }}">
                                            {{ $block['title'] ?? 'Статьи, которые помогают сначала понять, а потом уже что-то делать' }}
                                        </h1>
                                        <p class="{{ $blockCopyClass }}">
                                            {{ $block['description'] ?? 'Здесь не “полезный контент ради контента”. Здесь разборы того, что обычно всплывает в договорах, списаниях и переплатах.' }}
                                        </p>
                                        <div class="{{ $blockActionsClass }}">
                                            @if (! empty($block['primary_label']) && ! empty($block['primary_url']))
                                                <x-button href="{{ $block['primary_url'] }}" variant="{{ $blockButtonPreset['primary'] }}" size="sm">{{ $block['primary_label'] }}</x-button>
                                            @endif
                                            @if (! empty($block['secondary_label']) && ! empty($block['secondary_url']))
                                                <x-button href="{{ $block['secondary_url'] }}" variant="{{ $blockButtonPreset['secondary'] }}" size="sm">{{ $block['secondary_label'] }}</x-button>
                                            @endif
                                        </div>

                                        <div class="{{ $blockFilterClass }}" aria-label="Темы статей">
                                            @foreach ($clusters as $cluster)
                                                @php
                                                    $isActive = $activeCluster === $cluster['slug'];
                                                    $clusterUrl = $cluster['slug'] === 'all'
                                                        ? route('blog.index')
                                                        : route('blog.index', ['cluster' => $cluster['slug']]);
                                                @endphp
                                                <a href="{{ $clusterUrl }}" class="ring-focus simple-filter-chip{{ $isActive ? ' simple-filter-chip--active' : '' }}">
                                                    <span>{{ $cluster['label'] }}</span>
                                                    <strong>{{ $cluster['count'] }}</strong>
                                                </a>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </section>
                        @break

                    @case('topic_hubs')
                        @if (! empty($topicHubs))
                            <section class="{{ $blockSectionClass }}">
                                <div class="{{ $blockContainerClass }}">
                                    <div class="{{ $blockShellClass }}">
                                        <div class="{{ $blockHeadClass }}">
                                            <h2 class="{{ $blockTitleSectionClass }}">{{ $block['title'] ?? 'Точечные подборки' }}</h2>
                                            <p>{{ $block['description'] ?? 'Отдельные входные страницы под самые сильные сценарии: АО КИТ, ЕЮС, автокредитные допуслуги и страховки по банкам.' }}</p>
                                        </div>

                                        <div class="simple-article-grid">
                                            @foreach (! empty($block['limit']) ? array_slice($topicHubs, 0, (int) $block['limit']) : $topicHubs as $hub)
                                                <article class="simple-article-card">
                                                    <div class="editorial-meta">
                                                        <span>Подборка по теме</span>
                                                        <span>{{ $hub['count'] }} статей</span>
                                                    </div>

                                                    <h2 class="line-item-title">
                                                        <a href="{{ route('blog.hub.show', ['slug' => $hub['slug']]) }}" class="ring-focus rounded-lg transition hover:text-slate-700">
                                                            {{ $hub['title'] }}
                                                        </a>
                                                    </h2>

                                                    <p class="line-item-copy">{{ $hub['description'] }}</p>

                                                    <a href="{{ route('blog.hub.show', ['slug' => $hub['slug']]) }}" class="ring-focus simple-case-cta-link">Открыть подборку</a>
                                                </article>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </section>
                        @endif
                        @break

                    @case('cluster_hubs')
                        @if (! empty($clusterHubs))
                            <section class="{{ $blockSectionClass }}">
                                <div class="{{ $blockContainerClass }}">
                                    <div class="{{ $blockShellClass }}">
                                        <div class="{{ $blockHeadClass }}">
                                            <h2 class="{{ $blockTitleSectionClass }}">{{ $block['title'] ?? 'Подборки по темам' }}</h2>
                                            <p>{{ $block['description'] ?? 'Если хотите не просто листать общий блог, а зайти в одну тему глубже, начинайте с подборки: там уже собраны похожие статьи в одном месте.' }}</p>
                                        </div>

                                        <div class="simple-article-grid">
                                            @foreach (! empty($block['limit']) ? array_slice($clusterHubs, 0, (int) $block['limit']) : $clusterHubs as $hub)
                                                <article class="simple-article-card">
                                                    <div class="editorial-meta">
                                                        <span>{{ $hub['label'] }}</span>
                                                        <span>{{ $hub['count'] }} материалов</span>
                                                    </div>

                                                    <h2 class="line-item-title">
                                                        <a href="{{ route('blog.cluster.show', ['cluster' => $hub['slug']]) }}" class="ring-focus rounded-lg transition hover:text-slate-700">
                                                            {{ $hub['title'] }}
                                                        </a>
                                                    </h2>

                                                    <p class="line-item-copy">{{ $hub['description'] }}</p>

                                                    <a href="{{ route('blog.cluster.show', ['cluster' => $hub['slug']]) }}" class="ring-focus simple-case-cta-link">Открыть подборку</a>
                                                </article>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </section>
                        @endif
                        @break

                    @case('featured_articles')
                        @php
                            $featureItems = $curatedArticleBlocks[$loop->index] ?? $featuredArticles;
                            $featureItems = ! empty($block['limit']) ? array_slice($featureItems, 0, (int) $block['limit']) : $featureItems;
                        @endphp
                        @if ($featureItems !== [])
                            <section class="{{ $blockSectionClass }}">
                                <div class="{{ $blockContainerClass }}">
                                    <div class="{{ $blockShellClass }}">
                                        <div class="{{ $blockHeadClass }}">
                                            <h2 class="{{ $blockTitleSectionClass }}">{{ $activeCluster === 'all' ? ($block['title'] ?? 'С чего начать') : ($block['title_cluster'] ?? $block['title'] ?? 'Сильные статьи по этой теме') }}</h2>
                                            <p>
                                                {{ $activeCluster === 'all'
                                                    ? ($block['description'] ?? 'Три материала, которые быстрее всего дают картину по документам, суммам и следующему шагу.')
                                                    : ($block['description_cluster'] ?? $block['description'] ?? 'Короткий вход в тему: сначала базовые разборы, потом уже точечные страницы и документы.')
                                                }}
                                            </p>
                                        </div>

                                        <div class="simple-article-grid">
                                            @foreach ($featureItems as $article)
                                                @php
                                                    $isCaseArticle = ($article['format'] ?? null) === 'Кейс возврата' && is_array($article['case_hero'] ?? null);
                                                    $caseHero = $isCaseArticle ? $article['case_hero'] : [];
                                                    $caseFacts = $isCaseArticle ? $casePreviewFacts($article, 2) : [];
                                                    $caseAmount = trim((string) ($caseHero['amount'] ?? ''));
                                                    $caseImage = trim((string) ($caseHero['image'] ?? ''));
                                                    $caseImageAlt = trim((string) ($caseHero['image_alt'] ?? $article['title']));
                                                    $caseEyebrow = trim((string) ($caseHero['eyebrow'] ?? 'Реальный кейс'));
                                                @endphp
                                                <article class="simple-article-card{{ $isCaseArticle ? ' simple-article-card--case' : '' }}">
                                                    @if ($isCaseArticle && $caseImage !== '')
                                                        <a href="{{ route('blog.show', ['slug' => $article['slug']]) }}" class="ring-focus simple-article-card-media">
                                                            <img src="{{ $caseImage }}" alt="{{ $caseImageAlt }}" class="simple-article-card-media-image" loading="lazy">
                                                        </a>
                                                    @endif

                                                    <div class="editorial-meta{{ $isCaseArticle ? ' editorial-meta--case-card' : '' }}">
                                                        @if ($isCaseArticle)
                                                            <span>{{ $caseEyebrow !== '' ? $caseEyebrow : 'Реальный кейс' }}</span>
                                                            <span>{{ $article['cluster_label'] }}</span>
                                                        @else
                                                            <span>{{ $article['cluster_label'] }}</span>
                                                            <span>{{ $article['updated_at'] }}</span>
                                                        @endif
                                                    </div>

                                                    @if ($isCaseArticle && $caseAmount !== '')
                                                        <p class="simple-article-card-amount">{{ $caseAmount }}</p>
                                                    @endif

                                                    <h2 class="line-item-title">
                                                        <a href="{{ route('blog.show', ['slug' => $article['slug']]) }}" class="ring-focus rounded-lg transition hover:text-slate-700">
                                                            {{ $article['title'] }}
                                                        </a>
                                                    </h2>

                                                    <p class="line-item-copy">{{ $article['excerpt'] }}</p>

                                                    @if ($isCaseArticle && $caseFacts !== [])
                                                        <dl class="simple-article-card-facts">
                                                            @foreach ($caseFacts as $fact)
                                                                <div class="simple-article-card-fact">
                                                                    <dt>{{ $fact['label'] }}</dt>
                                                                    <dd>{{ $fact['value'] }}</dd>
                                                                </div>
                                                            @endforeach
                                                        </dl>
                                                    @endif

                                                    @if ($isCaseArticle)
                                                        <p class="text-sm leading-7 text-slate-500">Обновлено {{ $article['updated_at'] }}</p>
                                                    @endif

                                                    <a href="{{ route('blog.show', ['slug' => $article['slug']]) }}" class="ring-focus simple-case-cta-link">{{ $isCaseArticle ? 'Посмотреть кейс' : 'Открыть статью' }}</a>
                                                </article>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </section>
                        @endif
                        @break

                    @case('article_list')
                        @php
                            $listItems = $curatedArticleBlocks[$loop->index] ?? $articles;
                            $listItems = ! empty($block['limit']) ? array_slice($listItems, 0, (int) $block['limit']) : $listItems;
                        @endphp
                        <section class="{{ $blockSectionClass }}">
                            <div class="{{ $blockContainerClass }}">
                                <div class="{{ $blockShellClass }}">
                                    <div class="{{ $blockHeadClass }}">
                                        <h2 class="{{ $blockTitleSectionClass }}">{{ $activeCluster === 'all' ? ($block['title'] ?? 'Все статьи') : ($block['title_cluster'] ?? $block['title'] ?? 'Все статьи по теме') }}</h2>
                                        <p>{{ $block['description'] ?? 'Всего материалов:' }} {{ count($listItems) }}.</p>
                                    </div>

                                    <div class="line-list">
                                        @foreach ($listItems as $article)
                                            @php
                                                $isCaseArticle = ($article['format'] ?? null) === 'Кейс возврата' && is_array($article['case_hero'] ?? null);
                                                $caseHero = $isCaseArticle ? $article['case_hero'] : [];
                                                $caseFacts = $isCaseArticle ? $casePreviewFacts($article, 2) : [];
                                                $caseAmount = trim((string) ($caseHero['amount'] ?? ''));
                                                $caseImage = trim((string) ($caseHero['image'] ?? ''));
                                                $caseImageAlt = trim((string) ($caseHero['image_alt'] ?? $article['title']));
                                                $caseEyebrow = trim((string) ($caseHero['eyebrow'] ?? 'Реальный кейс'));
                                                $articleCardClass = trim((! $loop->first ? 'simple-divider ' : '').($isCaseArticle ? 'simple-case-preview' : 'space-y-3'));
                                            @endphp
                                            <article class="{{ $articleCardClass }}">
                                                @if ($isCaseArticle)
                                                    @if ($caseImage !== '')
                                                        <a href="{{ route('blog.show', ['slug' => $article['slug']]) }}" class="ring-focus simple-case-preview-media">
                                                            <img src="{{ $caseImage }}" alt="{{ $caseImageAlt }}" loading="lazy">
                                                        </a>
                                                    @endif

                                                    <div class="simple-case-preview-copy">
                                                        <div class="editorial-meta editorial-meta--case-card">
                                                            <span>{{ $caseEyebrow !== '' ? $caseEyebrow : 'Реальный кейс' }}</span>
                                                            <span>{{ $article['cluster_label'] }}</span>
                                                            <span>{{ $article['read_time'] }}</span>
                                                        </div>

                                                        @if ($caseAmount !== '')
                                                            <p class="simple-case-preview-amount">{{ $caseAmount }}</p>
                                                        @endif

                                                        <h2 class="line-item-title">
                                                            <a href="{{ route('blog.show', ['slug' => $article['slug']]) }}" class="ring-focus rounded-lg transition hover:text-slate-700">
                                                                {{ $article['title'] }}
                                                            </a>
                                                        </h2>

                                                        <p class="line-item-copy max-w-3xl">{{ $article['excerpt'] }}</p>

                                                        @if ($caseFacts !== [])
                                                            <dl class="simple-case-preview-facts">
                                                                @foreach ($caseFacts as $fact)
                                                                    <div class="simple-case-preview-fact">
                                                                        <dt>{{ $fact['label'] }}</dt>
                                                                        <dd>{{ $fact['value'] }}</dd>
                                                                    </div>
                                                                @endforeach
                                                            </dl>
                                                        @endif

                                                        <div class="simple-case-preview-footer">
                                                            <p class="text-sm leading-7 text-slate-500">Обновлено {{ $article['updated_at'] }}</p>
                                                            <a href="{{ route('blog.show', ['slug' => $article['slug']]) }}" class="ring-focus simple-case-cta-link">Посмотреть кейс</a>
                                                        </div>
                                                    </div>
                                                @else
                                                    <div class="editorial-meta">
                                                        <span>{{ $article['cluster_label'] }}</span>
                                                        @if (($article['category'] ?? null) !== ($article['cluster_label'] ?? null))
                                                            <span>{{ $article['category'] }}</span>
                                                        @endif
                                                        @if (! empty($article['format']))
                                                            <span>{{ $article['format'] }}</span>
                                                        @endif
                                                        <span>{{ $article['read_time'] }}</span>
                                                    </div>

                                                    <h2 class="line-item-title">
                                                        <a href="{{ route('blog.show', ['slug' => $article['slug']]) }}" class="ring-focus rounded-lg transition hover:text-slate-700">
                                                            {{ $article['title'] }}
                                                        </a>
                                                    </h2>

                                                    <p class="line-item-copy max-w-3xl">{{ $article['excerpt'] }}</p>

                                                    <p class="text-sm leading-7 text-slate-500">Обновлено {{ $article['updated_at'] }}</p>
                                                @endif
                                            </article>
                                        @endforeach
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
