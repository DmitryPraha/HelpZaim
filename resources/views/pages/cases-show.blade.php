@extends('layouts.app')

@php
    $caseMarker = trim((string) ($case['marker'] ?? ''));
    $caseAmountRefunded = trim((string) ($case['amount_refunded_label'] ?? ''));
    $caseAmountDisputed = trim((string) ($case['amount_disputed_label'] ?? ''));
    $caseTimeline = trim((string) ($case['timeline_label'] ?? ''));
    $caseExtraFee = trim((string) ($case['extra_fee_label'] ?? ''));
    $caseNetResult = trim((string) ($case['net_result_label'] ?? ''));
    $gallery = is_array($case['gallery'] ?? null) ? $case['gallery'] : [];
    $resultImage = $gallery[0] ?? null;
    $galleryCount = count($gallery);
    $caseProofDates = array_values(array_filter(
        is_array($case['proof_dates'] ?? null) ? $case['proof_dates'] : [],
        static fn (mixed $item): bool => is_string($item) && trim($item) !== ''
    ));

    if ($caseProofDates === []) {
        $caseProofDates = array_values(array_unique(array_filter(array_map(
            static fn (mixed $item): ?string => is_array($item) && is_string($item['refund_date'] ?? null)
                ? trim((string) $item['refund_date'])
                : null,
            $gallery
        ))));
    }

    $whatWeDid = array_values(array_filter(
        is_array($case['what_we_did'] ?? null) ? $case['what_we_did'] : [],
        static fn (mixed $step): bool => is_string($step) && trim($step) !== ''
    ));
    $heroSummaryList = array_slice($whatWeDid, 0, 3);

    if ($heroSummaryList === []) {
        $heroSummaryList = array_values(array_filter([
            $caseMarker !== '' ? 'Нашли основание для возврата по документам.' : null,
            ! empty($case['breakdown']) ? 'Собрали сумму не по одному платежу, а по всей истории.' : null,
            $caseTimeline !== '' ? 'Возврат уложился в '.$caseTimeline.'.' : null,
        ]));
    }

    $problemCards = [];

    if ($caseMarker !== '') {
        $problemCards[] = [
            'title' => 'Что нашли',
            'copy' => $caseMarker,
        ];
    }

    if (! empty($case['breakdown'])) {
        $problemCards[] = [
            'title' => 'Не один платёж',
            'copy' => 'Возврат собирался из нескольких сумм внутри одной истории, а не из одного очевидного списания.',
        ];
    }

    if (! empty($case['proof_dates'])) {
        $problemCards[] = [
            'title' => 'Нужна вся история',
            'copy' => 'Деньги заходили несколькими поступлениями, поэтому важно было собрать всю картину по документам.',
        ];
    } elseif ($caseAmountDisputed !== '') {
        $problemCards[] = [
            'title' => 'Сумма в споре',
            'copy' => $caseAmountDisputed,
        ];
    }

    if ($caseTimeline !== '' && count($problemCards) < 3) {
        $problemCards[] = [
            'title' => 'Срок возврата',
            'copy' => $caseTimeline,
        ];
    }

    $problemCards = array_slice($problemCards, 0, 3);

    $heroLead = $caseAmountRefunded !== ''
        ? 'Нашли основание для возврата по документам и вернули клиенту '.$caseAmountRefunded.'.'
        : $case['situation'];

    $resultHeadline = $caseAmountRefunded !== ''
        ? 'Клиенту вернули '.$caseAmountRefunded
        : 'Чем закончился спор';

@endphp

@section('title', $case['title'].' | '.config('app.name', 'HelpZaim'))
@section('description', $case['situation'])
@section('robots', ! empty($previewMode) ? 'noindex,nofollow' : 'index,follow,max-image-preview:large')
@section('body_class', 'page-cases-simple')

@section('content')
    <section class="section-shell pb-24 pt-10 sm:pb-28 sm:pt-14">
        <div class="page-stream case-story-page">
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

            <section class="page-column-wide">
                <div class="case-product-hero">
                    <div class="case-product-hero__content">
                        <span class="eyebrow">{{ $case['eyebrow'] }}</span>
                        <h1 class="case-product-hero__title">{{ $case['title'] }}</h1>
                        <p class="case-product-hero__lead">{{ $heroLead }}</p>

                        <div class="case-product-hero__tags">
                            @if ($caseMarker !== '')
                                <div class="case-product-tag-card">
                                    <span>Что нашли</span>
                                    <strong>{{ $caseMarker }}</strong>
                                </div>
                            @endif

                            @if ($caseAmountDisputed !== '')
                                <div class="case-product-tag-card">
                                    <span>Сумма в споре</span>
                                    <strong>{{ $caseAmountDisputed }}</strong>
                                </div>
                            @elseif ($caseTimeline !== '')
                                <div class="case-product-tag-card">
                                    <span>Срок возврата</span>
                                    <strong>{{ $caseTimeline }}</strong>
                                </div>
                            @endif
                        </div>

                        <div class="case-product-hero__actions">
                            <x-button href="{{ route('check.index') }}" size="lg">Проверить договор</x-button>
                            <x-button href="{{ route('cases.index') }}" variant="secondary" size="lg">Смотреть кейсы</x-button>
                        </div>
                    </div>

                    <aside class="case-product-hero__summary">
                        @if ($caseAmountRefunded !== '')
                            <span class="eyebrow">Вернули</span>
                            <div class="case-product-hero__amount">{{ $caseAmountRefunded }}</div>
                        @endif

                        <ul class="case-product-hero__list">
                            @foreach ($heroSummaryList as $item)
                                <li>{{ \Illuminate\Support\Str::limit($item, 92) }}</li>
                            @endforeach
                        </ul>

                        <div class="case-product-hero__summary-facts">
                            @if ($caseProofDates !== [])
                                <div class="case-product-summary-fact">
                                    <span>Дата возврата</span>
                                    <strong>{{ $caseProofDates[0] }}</strong>
                                </div>
                            @endif

                            @if ($caseExtraFee !== '')
                                <div class="case-product-summary-fact">
                                    <span>Стоимость работы</span>
                                    <strong>{{ $caseExtraFee }}</strong>
                                </div>
                            @endif

                            @if ($caseNetResult !== '')
                                <div class="case-product-summary-fact">
                                    <span>Осталось клиенту</span>
                                    <strong>+{{ $caseNetResult }}</strong>
                                </div>
                            @endif
                        </div>
                    </aside>
                </div>
            </section>

            @if ($problemCards !== [])
                <section class="page-column-wide">
                    <div class="case-product-section-card">
                        <div class="simple-section-head">
                            <p class="eyebrow">Что было</p>
                            <h2>Где лежала проблема</h2>
                        </div>

                        <div class="case-product-problem-grid">
                            @foreach ($problemCards as $card)
                                <article class="case-product-problem-card">
                                    <h3>{{ $card['title'] }}</h3>
                                    <p>{{ $card['copy'] }}</p>
                                </article>
                            @endforeach
                        </div>
                    </div>
                </section>
            @endif

            @if ($whatWeDid !== [])
                <section class="page-column-wide">
                    <div class="case-product-section-card">
                        <div class="simple-section-head">
                            <p class="eyebrow">Что сделали</p>
                            <h2>Как собирали позицию</h2>
                        </div>

                        <div class="case-product-steps-grid">
                            @foreach (array_slice($whatWeDid, 0, 3) as $step)
                                <article class="case-product-step-card">
                                    <span>{{ str_pad((string) ($loop->iteration), 2, '0', STR_PAD_LEFT) }}</span>
                                    <p>{{ $step }}</p>
                                </article>
                            @endforeach
                        </div>
                    </div>
                </section>
            @endif

            <section class="page-column-wide">
                <div class="case-product-result{{ is_array($resultImage) ? '' : ' case-product-result--single' }}">
                    <div class="case-product-result__content">
                        <span class="eyebrow">Результат</span>
                        <h2>{{ $resultHeadline }}</h2>
                        <p>{{ $case['result'] }}</p>
                    </div>

                    @if (is_array($resultImage))
                        <div class="case-product-result__image">
                            <div class="case-product-gallery" data-case-gallery>
                                <div class="case-product-gallery__viewport">
                                    @foreach ($gallery as $image)
                                        <a
                                            href="{{ $image['image'] }}"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="case-product-gallery__slide{{ $loop->first ? ' is-active' : '' }}"
                                            data-case-gallery-slide
                                            aria-hidden="{{ $loop->first ? 'false' : 'true' }}"
                                        >
                                            <img src="{{ $image['image'] }}" alt="{{ $image['alt'] }}">
                                        </a>
                                    @endforeach

                                    @if ($galleryCount > 1)
                                        <button type="button" class="case-product-gallery__nav case-product-gallery__nav--prev" data-case-gallery-prev aria-label="Предыдущий скрин">
                                            <span aria-hidden="true">‹</span>
                                        </button>
                                        <button type="button" class="case-product-gallery__nav case-product-gallery__nav--next" data-case-gallery-next aria-label="Следующий скрин">
                                            <span aria-hidden="true">›</span>
                                        </button>
                                    @endif
                                </div>

                                @if ($galleryCount > 1)
                                    <div class="case-product-gallery__thumbs" role="tablist" aria-label="Скрины по кейсу">
                                        @foreach ($gallery as $image)
                                            <button
                                                type="button"
                                                class="case-product-gallery__thumb{{ $loop->first ? ' is-active' : '' }}"
                                                data-case-gallery-thumb
                                                data-case-gallery-index="{{ $loop->index }}"
                                                aria-label="Показать скрин {{ $loop->iteration }}"
                                                aria-selected="{{ $loop->first ? 'true' : 'false' }}"
                                                role="tab"
                                            >
                                                <img src="{{ $image['image'] }}" alt="{{ $image['alt'] }}">
                                            </button>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endif
                </div>
            </section>

            @if ($relatedCases !== [])
                <section class="page-column-wide">
                    <div class="simple-section-head">
                        <p class="eyebrow">Похожие кейсы</p>
                        <h2>Ещё кейсы</h2>
                    </div>

                    <div class="cases-grid case-product-related-grid">
                        @foreach (array_slice($relatedCases, 0, 3) as $relatedCase)
                            <article class="case-product-related-card">
                                @if (! empty($relatedCase['gallery'][0]['image']))
                                    <a href="{{ $relatedCase['url'] }}" class="case-product-related-card__media">
                                        <img src="{{ $relatedCase['gallery'][0]['image'] }}" alt="{{ $relatedCase['gallery'][0]['alt'] ?? $relatedCase['title'] }}">
                                    </a>
                                @endif
                                <span>{{ $relatedCase['eyebrow'] }}</span>
                                <h3>{{ $relatedCase['amount_refunded_label'] ?? $relatedCase['amount_disputed_label'] }}</h3>
                                <p>{{ \Illuminate\Support\Str::limit((string) ($relatedCase['title'] ?? ''), 72) }}</p>
                                <a href="{{ $relatedCase['url'] }}" class="ring-focus">Открыть кейс</a>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endif

            <section class="page-column-wide">
                <div class="cases-index-final-card">
                    <div class="cases-index-final-copy">
                        <p class="eyebrow">Следующий шаг</p>
                        <h2>Если хотите понять, есть ли у вас такая же перспектива, пришлите документы</h2>
                        <p>Посмотрим договор, условия подключения услуги и скажем, можно ли по вашей ситуации собрать такой же возврат.</p>
                    </div>

                    <div class="cases-index-final-actions">
                        <x-button href="{{ route('check.index') }}" size="lg">Проверить договор</x-button>
                        <x-button href="{{ route('cases.index') }}" variant="secondary" size="lg">Смотреть кейсы</x-button>
                    </div>
                </div>
            </section>
        </div>
    </section>
@endsection
