@foreach ($cases as $case)
    <article class="home-case-card @if($loop->first) home-case-card--accent @endif">
        <div class="home-case-amount">{{ $case['amount_refunded_label'] ?? $case['amount_disputed_label'] }}</div>
        <h3>
            <a href="{{ $case['url'] }}" class="ring-focus home-case-link">{{ $case['title'] }}</a>
        </h3>
        <p>{{ $case['result'] }}</p>
        <a href="{{ $case['url'] }}" class="ring-focus home-case-cta">Открыть кейс</a>
    </article>
@endforeach
