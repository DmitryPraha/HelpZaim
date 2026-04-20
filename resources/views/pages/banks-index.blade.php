@extends('layouts.app')

@section('title', 'Страницы по банкам | '.config('app.name', 'HelpZaim'))
@section('description', 'Страницы по банкам: страховка по кредиту, ипотеке, пакеты услуг и проверка договорной схемы.')

@section('content')
    <section class="section-shell pb-24 pt-10 sm:pb-28 sm:pt-14">
        <div class="page-stream">
            <section class="page-column-wide">
                <div class="max-w-5xl space-y-7">
                    <p class="eyebrow">Банки</p>
                    <h1 class="balance text-[3rem] font-semibold text-ink sm:text-[3.8rem] lg:text-[4.5rem]">
                        Страницы по банкам: страховка, пакеты услуг и проверка договора
                    </h1>
                    <p class="page-lead max-w-4xl">
                        Если вам удобнее идти от конкретного банка, а не от общей услуги, здесь собраны стартовые страницы по самым частым банковским сценариям.
                    </p>
                </div>
            </section>

            <section class="section-shell">
                <div class="page-column-wide">
                    <div class="line-list">
                        @foreach ($banks as $bank)
                            <article class="@if (! $loop->first) simple-divider @endif space-y-3">
                                <div class="editorial-meta">
                                    <span>Банк</span>
                                    @if (! empty($bank['domain']))
                                        <span>{{ $bank['domain'] }}</span>
                                    @endif
                                </div>
                                <h2 class="line-item-title">
                                    <a href="{{ $bank['url'] }}" class="ring-focus rounded-lg transition hover:text-slate-700">{{ $bank['brand_name'] }}</a>
                                </h2>
                                <p class="line-item-copy max-w-4xl">{{ $bank['excerpt'] }}</p>
                            </article>
                        @endforeach
                    </div>
                </div>
            </section>

            @if ($featuredCases !== [])
                <section class="section-shell">
                    <div class="page-column">
                        <div class="section-head">
                            <p class="eyebrow">Для ориентира</p>
                            <h2 class="section-title">Несколько кейсов, чтобы было понятно, что именно здесь ищут</h2>
                        </div>

                        <div class="line-list mt-10">
                            @foreach ($featuredCases as $case)
                                <article class="@if (! $loop->first) simple-divider @endif space-y-3">
                                    <h3 class="line-item-title">
                                        <a href="{{ $case['url'] }}" class="ring-focus rounded-lg transition hover:text-slate-700">{{ $case['title'] }}</a>
                                    </h3>
                                    <p class="line-item-copy">{{ $case['result'] }}</p>
                                </article>
                            @endforeach
                        </div>
                    </div>
                </section>
            @endif
        </div>
    </section>
@endsection
