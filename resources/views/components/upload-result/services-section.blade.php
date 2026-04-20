@props([
    'resultView',
])

@php($refund = $resultView->refundServices)

<section class="result-dashboard-section">
    <div class="result-section-head">
        <div>
            <p class="summary-label">Состав суммы</p>
            <h2 class="result-section-title">Что вошло в расчёт</h2>
        </div>
        <p class="result-section-meta">
            {{ $refund->servicesCount() > 0 ? $refund->servicesCount().' '.trans_choice('услуга|услуги|услуг', $refund->servicesCount()) : 'Детали уточняются' }}
        </p>
    </div>

    <details class="result-services-disclosure">
        <summary class="result-services-toggle">
            <span>Показать, из чего состоит сумма</span>
            <span class="result-services-toggle-icon" aria-hidden="true">+</span>
        </summary>

        <div class="result-services-list">
            @foreach ($refund->items as $item)
                <div class="result-services-item">
                    <div class="result-services-copy">
                        <p class="result-services-title">{{ $item->label }}</p>
                    </div>
                    @if ($item->amountLabel !== '')
                        <p class="result-services-amount">{{ $item->amountLabel }}</p>
                    @endif
                </div>
            @endforeach
        </div>
    </details>
</section>
