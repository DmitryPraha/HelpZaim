@props([
    'article',
    'ctaLabel' => null,
])

@php
    $article = is_array($article ?? null) ? $article : [];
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

    $resolvedCta = is_string($ctaLabel) && trim($ctaLabel) !== ''
        ? trim($ctaLabel)
        : ($isCaseArticle ? 'Посмотреть кейс' : 'Открыть статью');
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

    <a href="{{ route('blog.show', ['slug' => $article['slug']]) }}" class="ring-focus simple-case-cta-link">{{ $resolvedCta }}</a>
</article>
