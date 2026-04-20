@props([
    'resultView',
])

@php($refund = $resultView->refundServices)

<section class="result-dashboard-section">
    @include('partials.public-quick-test', [
        'title' => 'Если сумма не нашлась автоматически',
        'text' => 'Быстрый тест сравнит ваш долг с нормальным диапазоном по ставке и покажет, есть ли явное расхождение.',
        'submitLabel' => 'Проверить по сумме',
        'contactBaseUrl' => $resultView->fallbackDiagnosticBaseUrl,
        'defaultProduct' => $refund->productType !== '' ? $refund->productType : 'mfo',
        'introLabel' => 'Fallback-тест',
    ])
</section>
