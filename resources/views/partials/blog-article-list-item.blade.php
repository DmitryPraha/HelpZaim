@props([
    'article',
    'divider' => false,
    'showFormat' => true,
])

@php
    $article = is_array($article ?? null) ? $article : [];
    $divider = (bool) $divider;
    $showFormat = (bool) $showFormat;
    $isCaseArticle = ($article['format'] ?? null) === 'Кейс возврата' && is_array($article['case_hero'] ?? null);
    $caseHero = $isCaseArticle ? $article['case_hero'] : [];
    $caseAmount = trim((string) ($caseHero['amount'] ?? ''));
    $caseImage = trim((string) ($caseHero['image'] ?? ''));
    $caseImageAlt = trim((string) ($caseHero['image_alt'] ?? $article['title'] ?? ''));
    $caseEyebrow = trim((string) ($caseHero['eyebrow'] ?? 'Реальный кейс'));
    $caseFacts = [];

    if ($isCaseArticle) {
        foreach (($caseHero['facts'] ?? []) as $fact) {
            $label = trim((string) ($fact['label'] ?? ''));
            $value = trim((string) ($fact['value'] ?? ''));

            if ($label === '' || $value === '') {
                continue;
            }

            $caseFacts[] = [
                'label' => $label,
                'value' => $value,
            ];

            if (count($caseFacts) >= 2) {
                break;
            }
        }
    }

    $articleCardClass = trim(($divider ? 'simple-divider ' : '').($isCaseArticle ? 'simple-case-preview' : 'space-y-3'));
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
            @if ($showFormat && ! empty($article['format']))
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
