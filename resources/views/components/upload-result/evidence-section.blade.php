@props([
    'resultView',
])

@php($facts = $resultView->facts)

<section class="result-dashboard-section">
    <div class="result-section-head">
        <div>
            <p class="summary-label">Доказательства</p>
            <h2 class="result-section-title">По каким файлам это видно</h2>
        </div>
    </div>

    <div class="result-details-grid">
        <div class="workspace-panel-subtle px-4 py-4">
            <p class="summary-label">Загруженные файлы</p>
            <div class="workspace-list mt-3">
                @foreach ($facts->uploadedFiles as $document)
                    <div class="workspace-list-item">
                        <span>
                            @if (! empty($document['role_label']))
                                {{ $document['role_label'] }}:
                            @endif
                            {{ $document['original_name'] }}
                            @if (! empty($document['source_archive']))
                                <span class="text-slate-400">· из архива {{ $document['source_archive'] }}</span>
                            @endif
                        </span>
                        <span class="text-slate-500">{{ number_format(((int) ($document['size'] ?? 0)) / 1024 / 1024, 1, ',', ' ') }} МБ</span>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="workspace-panel-subtle px-4 py-4">
            <p class="summary-label">Адресат</p>
            <p class="mt-3 text-sm font-semibold text-ink">{{ $facts->recipientDisplay() }}</p>
            @if ($facts->recommendedChannel !== '')
                <p class="mt-2 text-sm leading-6 text-slate-500">{{ $facts->recommendedChannel }}</p>
            @endif
            @if ($facts->recipientLegalAddress !== '')
                <p class="mt-2 text-sm leading-6 text-slate-500">{{ $facts->recipientLegalAddress }}</p>
            @endif
        </div>
    </div>

    <div class="decision-inline-note">
        Возврат может называться по-разному: переплата, отмена операции, излишне перечисленная сумма. Но по сути это те же деньги после отказа от страховок и дополнительных услуг.
    </div>
</section>
