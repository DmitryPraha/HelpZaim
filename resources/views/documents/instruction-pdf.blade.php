@php
    $instruction = $instruction ?? [];
@endphp
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <style>
        body {
            font-family: "DejaVu Sans", sans-serif;
            color: #0f172a;
            font-size: 12px;
            line-height: 1.6;
            margin: 0;
        }

        .wrap {
            padding: 24px 28px;
        }

        .title {
            text-align: center;
            font-weight: 700;
            font-size: 15px;
            margin: 8px 0 16px;
        }

        .card {
            border: 1px solid #cbd5e1;
            border-radius: 12px;
            padding: 12px 14px;
            margin: 14px 0;
        }

        .muted {
            color: #475569;
        }

        ul {
            margin: 8px 0 0 18px;
            padding: 0;
        }
    </style>
</head>
<body>
    <div class="wrap">
        <div class="title">{{ $instruction['title'] ?? 'Как отправить заявление' }}</div>
        <p>{{ $instruction['intro'] ?? '' }}</p>

        <div class="card">
            <strong>Общий канал:</strong>
            <p>{{ $instruction['channel_summary'] ?? '' }}</p>
        </div>

        <div class="card">
            <strong>Куда отправить:</strong>
            <ul>
                @forelse (($instruction['where_to_send'] ?? []) as $item)
                    <li>{{ $item }}</li>
                @empty
                    <li>Через официальный канал адресата</li>
                @endforelse
            </ul>
        </div>

        <div class="card">
            <strong>Что приложить:</strong>
            <ul>
                @forelse (($instruction['what_to_attach'] ?? []) as $item)
                    <li>{{ $item }}</li>
                @empty
                    <li>Копия договора и подтверждение списания, если оно есть</li>
                @endforelse
            </ul>
        </div>

        <div class="card">
            <strong>Что продублировать:</strong>
            <ul>
                @forelse (($instruction['what_to_duplicate'] ?? []) as $item)
                    <li>{{ $item }}</li>
                @empty
                    <li>Отдельное дублирование не требуется по текущему сценарию</li>
                @endforelse
            </ul>
        </div>

        <div class="card">
            <strong>Адресат:</strong>
            <p>{{ $instruction['recipient'] ?? '' }}</p>
            <p class="muted">{{ $instruction['recipient_role'] ?? '' }}</p>
            @if (!empty($instruction['recipient_legal_address']))
                <p class="muted">Юридический адрес: {{ $instruction['recipient_legal_address'] }}</p>
            @endif
            @if (!empty($instruction['recipient_requisites']))
                <p class="muted">Реквизиты: {{ $instruction['recipient_requisites'] }}</p>
            @endif
        </div>

        <p class="muted">Версия инструкции: {{ $instruction['template_version'] ?? 'n/a' }}</p>
        <p class="muted">Технический идентификатор анализа: {{ $instruction['technical_reference'] ?? $upload->uuid }}</p>
    </div>
</body>
</html>
