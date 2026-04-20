@props([
    'case',
    'ctaLabel' => 'Открыть кейс',
])

@php
    $case = is_array($case ?? null) ? $case : [];
    $primaryProof = is_array($case['gallery'][0] ?? null) ? $case['gallery'][0] : [];
    $image = trim((string) ($primaryProof['image'] ?? ''));
    $imageAlt = trim((string) ($primaryProof['alt'] ?? $case['title'] ?? ''));
    $amount = trim((string) ($case['amount_refunded_label'] ?? $case['amount_disputed_label'] ?? ''));
    $facts = [];

    $factCandidates = [
        ['label' => 'Дата', 'value' => trim((string) ($primaryProof['refund_date'] ?? ''))],
        ['label' => 'Отправитель', 'value' => trim((string) ($primaryProof['company_name'] ?? ''))],
        ['label' => 'Что нашли', 'value' => trim((string) ($case['marker'] ?? ''))],
        ['label' => 'Срок', 'value' => trim((string) ($case['timeline_label'] ?? ''))],
    ];

    foreach ($factCandidates as $candidate) {
        if ($candidate['label'] === '' || $candidate['value'] === '') {
            continue;
        }

        $facts[] = $candidate;

        if (count($facts) >= 2) {
            break;
        }
    }
@endphp

<article class="simple-article-card simple-article-card--case simple-case-result-card">
    @if ($image !== '')
        <a href="{{ $case['url'] }}" class="ring-focus simple-article-card-media">
            <img src="{{ $image }}" alt="{{ $imageAlt }}" class="simple-article-card-media-image" loading="lazy">
        </a>
    @endif

    <div class="editorial-meta editorial-meta--case-card">
        <span>{{ $case['eyebrow'] ?? 'Кейс возврата' }}</span>
        @if (! empty($case['timeline_label']))
            <span>{{ $case['timeline_label'] }}</span>
        @endif
    </div>

    @if ($amount !== '')
        <p class="simple-article-card-amount">{{ $amount }}</p>
    @endif

    <h3 class="line-item-title">
        <a href="{{ $case['url'] }}" class="ring-focus rounded-lg transition hover:text-slate-700">
            {{ $case['title'] }}
        </a>
    </h3>

    <p class="line-item-copy">{{ $case['result'] ?? '' }}</p>

    @if ($facts !== [])
        <dl class="simple-article-card-facts">
            @foreach ($facts as $fact)
                <div class="simple-article-card-fact">
                    <dt>{{ $fact['label'] }}</dt>
                    <dd>{{ $fact['value'] }}</dd>
                </div>
            @endforeach
        </dl>
    @endif

    <a href="{{ $case['url'] }}" class="ring-focus simple-case-cta-link">{{ $ctaLabel }}</a>
</article>
