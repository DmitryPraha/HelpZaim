<div class="result-compact-wrap">
    <section class="result-status-card">
        <p class="result-status-kicker">Идёт проверка</p>
        <h1 class="result-status-title">Проверяем договор</h1>
        <p class="result-status-copy">Обычно это занимает немного времени. Страница обновится сама, но можно проверить и вручную.</p>

        <div class="result-status-actions">
            <x-button href="{{ $resultView->refreshUrl }}" variant="secondary">
                Обновить
            </x-button>
        </div>
    </section>
</div>
