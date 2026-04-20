@props([
    'resultView',
])

@php($refund = $resultView->refundServices)
@php($decision = $resultView->decision)

<section class="result-verdict-card">
    <div class="result-verdict-head">
        <p class="result-verdict-amount">{{ $refund->refundAmount !== '' ? $refund->refundAmount : 'Сумма уточняется' }}</p>
        <p class="result-verdict-note">{{ $decision->amountNoteLabel }}</p>
    </div>

    <div class="result-progress" aria-hidden="true">
        <span class="result-progress-bar" style="width: {{ $decision->daysProgressPercent }}%"></span>
    </div>

    <div class="result-verdict-strip">
        <div class="result-deadline-chip {{ $decision->deadlineToneClass }}">
            <span class="result-deadline-icon">⏳</span>
            <span>{{ $decision->daysLeftLabel !== '' ? $decision->daysLeftLabel.' для подачи' : 'Срок уточню по документам' }}</span>
        </div>

        @if ($refund->serviceFeeDisplay !== '')
            <div class="result-fee-line">
                <span>{{ $refund->feeInlineLabel() }}</span>
            </div>
        @endif

        @if ($refund->compositionHint() !== '')
            <div class="result-composition-hint">
                {{ $refund->compositionHint() }}
            </div>
        @endif
    </div>
</section>
