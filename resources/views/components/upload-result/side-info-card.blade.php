@props([
    'resultView',
])

@php($facts = $resultView->facts)
@php($refund = $resultView->refundServices)

<section class="result-side-info-card">
    <p class="summary-label">Контекст</p>
    <div class="result-side-info-list">
        <div class="result-side-info-item">
            <span>Тип кейса</span>
            <strong>{{ $refund->productType !== '' ? $refund->productType : 'уточняется' }}</strong>
        </div>
        <div class="result-side-info-item">
            <span>Уверенность</span>
            <strong>{{ $refund->confidenceLabel() }}</strong>
        </div>
        <div class="result-side-info-item">
            <span>Компания</span>
            <strong>{{ $facts->companyDisplay() }}</strong>
        </div>
    </div>
</section>
