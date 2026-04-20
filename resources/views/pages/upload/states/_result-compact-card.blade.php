<div class="result-compact-wrap result-screen">
    <a href="{{ $resultView->backUrl }}" class="result-back-link">← Назад</a>

    <div class="result-compact-card">
        <x-upload-result.hero :result-view="$resultView" />
    </div>

    <x-upload-result.verdict-card :result-view="$resultView" />

    @if ($resultView->refundServices->items !== [])
        <x-upload-result.services-section :result-view="$resultView" />
    @elseif (! $resultView->refundServices->hasAutomaticEstimate())
        <x-upload-result.fallback-section :result-view="$resultView" />
    @endif

    <x-upload-result.next-step-card :result-view="$resultView" />
</div>
