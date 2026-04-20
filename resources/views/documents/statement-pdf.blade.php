@php
    $sections = $document['sections'] ?? [];
    $parties = $document['parties'] ?? [];
    $signing = $sections['signing'] ?? [];
    $borrower = is_array($borrowerData ?? null) ? $borrowerData : [];
    $contractDate = $templateReplacements['(дата заключения договора)'] ?? '';
    $contractNumber = $templateReplacements['(номер договора)'] ?? '';
    $refundAmount = $templateReplacements['(сумма возврата)'] ?? '';
    $borrowerName = trim((string) ($borrower['name'] ?? ($parties['sender_name'] ?? '')));
    $borrowerPhone = trim((string) ($borrower['phone'] ?? ''));
    $borrowerEmail = trim((string) ($borrower['email'] ?? ''));
    $borrowerPassport = trim((string) ($borrower['passport'] ?? ($parties['sender_identity'] ?? '')));
    $borrowerAddress = trim((string) ($borrower['address'] ?? ($parties['sender_address'] ?? '')));
    $signatureIssuedAt = trim((string) ($borrower['document_issue_date'] ?? ($parties['sender_document_issued_at'] ?? '')));
    $signatureIssuedBy = trim((string) ($borrower['document_issued_by'] ?? ($parties['sender_document_issued_by'] ?? '')));
    $borrowerLines = is_array($borrowerLines ?? null) ? $borrowerLines : [];
    $recipientDisplay = '';
    if (!empty($mfoLines[0]) && is_string($mfoLines[0])) {
        $recipientDisplay = preg_replace('/^\s*в\s+/u', '', $mfoLines[0]) ?? $mfoLines[0];
    }
    if ($recipientDisplay === '') {
        $recipientDisplay = trim((string) ($document['parties']['recipient'] ?? ($templateReplacements['[Наименование адресата]'] ?? '')));
    }
    if ($recipientDisplay !== '' && preg_match('/\b(ООО|АО|ПАО|МФК|МКК)\b/u', $recipientDisplay) !== 1) {
        $shortName = trim((string) ($templateReplacements['(название МФО)'] ?? ''));
        if ($shortName !== '') {
            $recipientDisplay = 'ООО «'.$shortName.'»';
        }
    }
@endphp
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <style>
        @page {
            margin: 20mm 16mm 18mm 16mm;
        }

        body {
            margin: 0;
            color: #111111;
            font-family: "DejaVu Serif", serif;
            font-size: 12px;
            line-height: 1.35;
        }

        body,
        p,
        div,
        span,
        li {
            font-size: 12px;
        }

        .document {
            width: 100%;
        }

        .recipient {
            text-align: right;
            margin-bottom: 14px;
        }

        .recipient-line {
            margin: 0;
        }

        .borrower {
            margin: 12px 0 10px;
            text-align: right;
        }

        .borrower-line {
            margin: 0;
        }

        .borrower-line--first {
            font-weight: 700;
        }

        .title {
            text-align: center;
            font-weight: 700;
            margin: 10px 0 2px;
            font-size: 12px;
        }

        .subtitle {
            text-align: center;
            font-weight: 700;
            margin: 0 0 12px;
            font-size: 12px;
        }

        p {
            margin: 0 0 10px;
            text-align: justify;
        }

        .service-line {
            margin: 0 0 4px 24px;
            text-align: justify;
        }

        .service-amount {
            margin: 0 0 10px 24px;
            text-align: justify;
        }

        .section-intro {
            margin-top: 10px;
            font-weight: 700;
        }

        .bullet-list {
            margin: 0 0 10px 18px;
            padding: 0;
        }

        .bullet-list li {
            margin: 0 0 5px;
            text-align: justify;
        }

        .signature-block {
            margin-top: 18px;
        }

        .signature-row {
            margin-top: 8px;
            white-space: nowrap;
        }

        .signature-image {
            display: inline-block;
            vertical-align: middle;
            width: 119px;
            height: 40px;
            object-fit: contain;
            margin: 0 10px 0 6px;
        }

        .muted {
            color: #333333;
        }
    </style>
</head>
<body>
    <div class="document">
        @if (!empty($mfoLines))
            <div class="recipient">
                @foreach ($mfoLines as $line)
                    <p class="recipient-line">{{ $line }}</p>
                @endforeach
            </div>
        @endif

        @if (!empty($borrowerLines))
            <div class="borrower">
                @foreach ($borrowerLines as $index => $line)
                    <p class="borrower-line {{ $index === 0 ? 'borrower-line--first' : '' }}">
                        @if ($index === 0)
                            Заявитель (заемщик): {{ $line }}
                        @else
                            {{ $line }}
                        @endif
                    </p>
                @endforeach
            </div>
        @endif

        <div class="title">ПРЕТЕНЗИЯ (ЗАЯВЛЕНИЕ)</div>
        <div class="subtitle">на возврат денежных средств по договору займа</div>

        <p>
            {{ $contractDate }} между мной и {{ $recipientDisplay }}
            был заключен Кредитный договор № {{ $contractNumber }} от {{ $contractDate }} (далее - Кредитный договор).
        </p>
        <p>
            При заключении договора мной было дано согласие на подключение к дополнительным услугам
            и программам страхования, а именно:
        </p>

        @foreach ($serviceLines as $line)
            @if (str_starts_with($line, 'Общая сумма'))
                <p class="section-intro">{{ $line }}</p>
            @elseif (preg_match('/^\d+\.\s/u', $line) === 1)
                <p class="service-line">{{ $line }}</p>
            @elseif (str_starts_with($line, 'Стоимость услуги'))
                <p class="service-amount">{{ $line }}</p>
            @else
                <p class="service-line">{{ $line }}</p>
            @endif
        @endforeach

        @foreach (($sections['legal_arguments'] ?? []) as $item)
            @if (is_string($item) && trim($item) !== '')
                <p>{{ $item }}</p>
            @endif
        @endforeach

        @if (!empty($sections['request_intro']))
            <p class="section-intro">{{ $sections['request_intro'] }}</p>
        @endif
        @if (!empty($sections['demands']))
            <ul class="bullet-list">
                @foreach (($sections['demands'] ?? []) as $item)
                    @if (is_string($item) && trim($item) !== '')
                        <li>{{ $item }}</li>
                    @endif
                @endforeach
            </ul>
        @endif

        @if (!empty($sections['attachments']))
            <p class="section-intro">Приложения:</p>
            <ul class="bullet-list">
                @foreach (($sections['attachments'] ?? []) as $item)
                    @if (is_string($item) && trim($item) !== '')
                        <li>{{ $item }}</li>
                    @endif
                @endforeach
            </ul>
        @endif

        @if (!empty($document['delivery_channel']))
            <p><strong>Рекомендуемый канал направления:</strong> {{ $document['delivery_channel'] }}</p>
        @endif

        <div class="signature-block">
            <p>Дата: {{ $signing['date_placeholder'] ?? now()->format('d.m.Y') }}</p>
            <div class="signature-row">
                <span>Подпись:</span>
                @if (!empty($signatureImageDataUri))
                    <img class="signature-image" src="{{ $signatureImageDataUri }}" alt="Подпись заявителя">
                @else
                    <span>____________</span>
                @endif
                <span>/ {{ $borrowerShortName ?: $borrowerName }}</span>
            </div>
        </div>

        @if ($signatureIssuedAt !== '' || $signatureIssuedBy !== '')
            <p class="muted" style="margin-top: 14px;">
                @if ($signatureIssuedAt !== '')
                    Дата выдачи: {{ $signatureIssuedAt }}.
                @endif
                @if ($signatureIssuedBy !== '')
                    Кем выдан: {{ $signatureIssuedBy }}.
                @endif
            </p>
        @endif

        @if ($refundAmount !== '')
            <p class="muted">Сумма возврата по расчету сервиса: {{ $refundAmount }}.</p>
        @endif
    </div>
</body>
</html>
