<div class="result-compact-wrap">
    <section class="result-status-card result-status-card--danger">
        <p class="result-status-kicker result-status-kicker--danger">Ошибка анализа</p>
        <h1 class="result-status-title">
            {{ $resultView->decision->analysisInfrastructureFailed ? 'Сервис анализа временно недоступен' : 'Не удалось проверить файл' }}
        </h1>
        <p class="result-status-copy">
            {{ $resultView->decision->friendlyFailureReason }}
        </p>

        <div class="result-status-actions">
            @if ($resultView->decision->analysisInfrastructureFailed)
                <x-button href="{{ $resultView->refreshUrl }}" variant="secondary">
                    Проверить снова
                </x-button>
            @endif
            <x-button href="{{ $resultView->backUrl }}">
                Проверить другие документы
            </x-button>
        </div>
    </section>
</div>
