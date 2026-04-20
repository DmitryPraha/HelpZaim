@props([
    'resultView',
])

@php($facts = $resultView->facts)
@php($dateMeta = '')
@php(
    $dateMeta = (function () use ($facts): string {
        $raw = $facts->actionDeadlineDate !== '' ? $facts->actionDeadlineDate : $facts->contractDate;
        if ($raw === '') {
            return '';
        }

        try {
            $date = new DateTimeImmutable($raw);
        } catch (\Throwable) {
            return $raw;
        }

        return $facts->actionDeadlineDate !== '' ? 'До '.$date->format('d.m.Y') : $date->format('d.m.Y');
    })()
)

<section class="result-compact-head">
    <p class="result-compact-kicker">Предварительный расчёт по этим документам</p>
    <h1 class="result-compact-title">{{ $resultView->decision->title }}</h1>

    <div class="result-hero-meta-line">
        <span>{{ $facts->companyDisplay() }}</span>
        @if ($facts->contractNumber !== '')
            <span>Договор №{{ $facts->contractNumber }}</span>
        @endif
        @if ($dateMeta !== '')
            <span>{{ $dateMeta }}</span>
        @endif
    </div>
</section>
