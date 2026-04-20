@php($refund = $resultView->refundServices)
@php($decision = $resultView->decision)
@php($facts = $resultView->facts)

@php($headline = match ($resultView->state) {
    'expired' => 'По этим документам можно было вернуть',
    'nothing_found' => 'По этим документам сумма не подтвердилась',
    default => 'По этим документам можно вернуть',
})
@php($deadlineLabel = $decision->daysLeftLabel !== '' ? $decision->daysLeftLabel : 'Срок уточню по документам')
@php($deadlineLabelLower = mb_strtolower($deadlineLabel))
@php($deadlineNote = match (true) {
    str_contains($deadlineLabelLower, 'выш') => 'Срок уже мог пройти, но по документам всё равно видно предварительную сумму.',
    str_contains($deadlineLabelLower, 'уточн') => 'Лучше написать сейчас, чтобы спокойно проверить документы и подтвердить сумму.',
    default => 'Лучше написать сейчас, чтобы спокойно проверить документы и подтвердить сумму.',
})

<div class="result-template-wrap">
    <section class="result-template-card">
        <p class="result-template-kicker">Предварительный расчёт</p>

        <h1 class="result-template-title">{{ $headline }}</h1>

        @if ($facts->companyName !== '')
            <p class="result-template-company">{{ $facts->companyName }}</p>
        @endif

        <p class="result-template-amount">
            {{ $refund->refundAmount !== '' ? $refund->refundAmount : 'Сумма уточняется' }}
        </p>

        <div class="result-template-deadline">
            <div class="result-template-deadline-row">
                <span>Срок для подачи</span>
                <strong>{{ $deadlineLabel }}</strong>
            </div>

            <div class="result-template-progress" aria-hidden="true">
                <span class="result-template-progress-bar" style="width: {{ $decision->daysProgressPercent }}%"></span>
            </div>

            <p class="result-template-deadline-copy">{{ $deadlineNote }}</p>
        </div>

        <p class="result-template-copy">
            Это предварительная сумма по текущим документам. Чтобы подтвердить расчёт и перейти дальше, напишите мне.
        </p>

        @if ($refund->serviceFeeDisplay !== '')
            <p class="result-template-fee">{{ $refund->feeInlineLabel() }}</p>
        @endif

        @if ($resultView->writeToMeUrl)
            <div class="result-template-action">
                <x-button href="{{ $resultView->writeToMeUrl }}" size="lg" class="result-template-cta">
                    Написать мне
                </x-button>
            </div>
        @endif
    </section>

    @if ($refund->items !== [])
        <details class="result-template-details">
            <summary class="result-template-summary">
                <span class="result-template-summary-title">Что входит в сумму</span>
                <span class="result-template-summary-meta">раскрыть</span>
            </summary>

            <div class="result-template-details-body">
                @foreach ($refund->items as $item)
                    <div class="result-template-line-item">
                        <div class="result-template-line-copy">
                            <p class="result-template-line-title">{{ $item->label }}</p>
                        </div>

                        @if ($item->amountLabel !== '')
                            <p class="result-template-line-amount">{{ $item->amountLabel }}</p>
                        @endif
                    </div>
                @endforeach
            </div>
        </details>
    @endif
</div>
