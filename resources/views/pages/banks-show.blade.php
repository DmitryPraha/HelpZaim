@extends('layouts.app')

@section('title', $bank['title'].' | '.config('app.name', 'HelpZaim'))
@section('description', $bank['excerpt'])

@section('content')
    <section class="section-shell pb-24 pt-10 sm:pb-28 sm:pt-14">
        <div class="page-stream">
            <section class="page-column-wide">
                <div class="max-w-5xl space-y-7">
                    <p class="eyebrow">Страница банка</p>
                    <h1 class="balance text-[3rem] font-semibold text-ink sm:text-[3.8rem] lg:text-[4.5rem]">
                        {{ $bank['title'] }}
                    </h1>
                    <p class="page-lead max-w-4xl">{{ $bank['intro'] }}</p>
                    <div class="flex flex-wrap gap-5">
                        <x-button href="{{ route('check.index') }}" size="sm">Отправить договор</x-button>
                        <x-button href="{{ route('cases.index') }}" variant="secondary" size="sm">Посмотреть кейсы</x-button>
                    </div>
                </div>
            </section>

            @foreach (($bank['sections'] ?? []) as $section)
                <section class="section-shell">
                    <div class="page-column">
                        <div class="section-head">
                            <p class="eyebrow">{{ $bank['brand_name'] }}</p>
                            <h2 class="section-title">{{ $section['title'] }}</h2>
                        </div>

                        @if (! empty($section['paragraphs']))
                            <div class="text-stream mt-10 max-w-3xl text-[1.06rem] leading-8 text-slate-700 sm:text-[1.12rem]">
                                @foreach ($section['paragraphs'] as $paragraph)
                                    <p>{{ $paragraph }}</p>
                                @endforeach
                            </div>
                        @endif

                        @if (! empty($section['list']))
                            <ul class="simple-list mt-8">
                                @foreach ($section['list'] as $item)
                                    <li>{{ $item }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </section>
            @endforeach

            @if (! empty($bank['topics']))
                <section class="section-shell">
                    <div class="page-column-wide">
                        <div class="section-head">
                            <p class="eyebrow">Куда дальше</p>
                            <h2 class="section-title">По {{ $bank['brand_name'] }} обычно смотрят вот эти направления</h2>
                        </div>

                        <div class="line-list mt-10">
                            @foreach ($bank['topics'] as $topic)
                                <article class="@if (! $loop->first) simple-divider @endif space-y-3">
                                    <h3 class="line-item-title">
                                        <a href="{{ $topic['href'] }}" class="ring-focus rounded-lg transition hover:text-slate-700">{{ $topic['title'] }}</a>
                                    </h3>
                                    <p class="line-item-copy">{{ $topic['description'] }}</p>
                                </article>
                            @endforeach
                        </div>
                    </div>
                </section>
            @endif

            @if (($relatedCases ?? []) !== [])
                <section class="section-shell">
                    <div class="page-column-wide">
                        <div class="section-head">
                            <p class="eyebrow">Кейсы рядом</p>
                            <h2 class="section-title">Похожие истории по этому банку</h2>
                        </div>

                        <div class="line-list mt-10">
                            @foreach ($relatedCases as $case)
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
            @elseif (($featuredCases ?? []) !== [])
                <section class="section-shell">
                    <div class="page-column-wide">
                        <div class="section-head">
                            <p class="eyebrow">Для ориентира</p>
                            <h2 class="section-title">Несколько кейсов, чтобы понять формат работы</h2>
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

            @if (! empty($bank['faq']))
                <section class="section-shell">
                    <div class="page-column">
                        <div class="section-head">
                            <p class="eyebrow">FAQ</p>
                            <h2 class="section-title">Частые вопросы по {{ $bank['brand_name'] }}</h2>
                        </div>

                        <div class="faq-stack mt-10">
                            @foreach ($bank['faq'] as $item)
                                <div class="@if (! $loop->first) simple-divider @endif faq-entry">
                                    <p class="faq-question">{{ $item['question'] }}</p>
                                    <p class="faq-answer">{{ $item['answer'] }}</p>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </section>
            @endif
        </div>
    </section>
@endsection
