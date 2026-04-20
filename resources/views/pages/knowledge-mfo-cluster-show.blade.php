@extends('layouts.app')

@section('title', $cluster['title'].' | HelpZaim')
@section('description', $cluster['excerpt'])
@section('canonical', route('mfo.cluster.show', ['slug' => $company['slug'], 'cluster' => $cluster['slug']]))
@section('og_type', 'article')

@push('structured-data')
    <script type="application/ld+json">
        {!! json_encode([
            '@'.'context' => 'https://schema.org',
            '@'.'type' => 'Article',
            'headline' => $cluster['title'],
            'description' => $cluster['excerpt'],
            'inLanguage' => 'ru-RU',
            'mainEntityOfPage' => route('mfo.cluster.show', ['slug' => $company['slug'], 'cluster' => $cluster['slug']]),
            'dateModified' => now()->toDateString(),
            'author' => [
                '@'.'type' => 'Organization',
                'name' => 'HelpZaim',
            ],
            'publisher' => [
                '@'.'type' => 'Organization',
                'name' => 'HelpZaim',
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) !!}
    </script>
@endpush

@section('content')
    <section class="section-shell pb-24 pt-10 sm:pb-28 sm:pt-14">
        <div class="page-stream">
            <section class="page-column-wide">
                <div class="max-w-4xl space-y-6">
                    <div class="editorial-meta">
                        <span>{{ $cluster['eyebrow'] }}</span>
                        <a href="{{ route('mfo.show', ['slug' => $company['slug']]) }}" class="ring-focus transition hover:text-ink">
                            {{ $company['brand_name'] }}
                        </a>
                        @if (! empty($company['domain']))
                            <span>{{ $company['domain'] }}</span>
                        @endif
                    </div>

                    <h1 class="balance text-[3rem] font-semibold text-ink sm:text-[3.7rem] lg:text-[4.25rem]">
                        {{ $cluster['title'] }}
                    </h1>

                    <p class="editorial-lead">{{ $cluster['intro'] }}</p>
                </div>
            </section>

            <section class="section-shell">
                <div class="page-column-wide">
                    <article class="editorial-body">
                        @foreach ($cluster['sections'] as $section)
                            <section>
                                <h2>{{ $section['title'] }}</h2>

                                @foreach (($section['paragraphs'] ?? []) as $paragraph)
                                    <p>{{ $paragraph }}</p>
                                @endforeach

                                @if (! empty($section['list']))
                                    <ul>
                                        @foreach ($section['list'] as $item)
                                            <li>{{ $item }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                            </section>
                        @endforeach

                        @if (! empty($cluster['cases']))
                            <section>
                                <h2>Три рабочих кейса</h2>
                                <div class="line-list">
                                    @foreach ($cluster['cases'] as $case)
                                        <article class="@if (! $loop->first) simple-divider @endif space-y-3">
                                            <h3>{{ $case['title'] }}</h3>
                                            <p>{{ $case['excerpt'] }}</p>
                                            <p>{{ $case['lead'] }}</p>
                                        </article>
                                    @endforeach
                                </div>
                            </section>
                        @endif

                        @if (! empty($cluster['faq']))
                            <section>
                                <h2>Частые вопросы</h2>
                                @include('partials.public-faq-stack', ['items' => $cluster['faq']])
                            </section>
                        @endif

                        <section>
                            <p class="eyebrow">Дальше</p>
                            <p class="editorial-note">Можно вернуться на общую страницу компании или сразу показать свой договор.</p>
                            <div class="mt-6 flex flex-wrap gap-5">
                                <x-button href="{{ route('mfo.show', ['slug' => $company['slug']]) }}" variant="secondary" size="sm">
                                    Общая страница компании
                                </x-button>
                                <x-button href="{{ route('check.index') }}" size="sm">Проверить договор</x-button>
                            </div>

                            @if (! empty($company['clusters']))
                                <div class="simple-divider mt-10 space-y-4">
                                    <p class="text-[1.12rem] font-semibold leading-8 text-ink">Ещё материалы по этой МФО</p>
                                    <ul class="simple-list">
                                        @foreach ($company['clusters'] as $item)
                                            @continue(($item['slug'] ?? '') === ($cluster['slug'] ?? ''))
                                            <li>
                                                <a href="{{ route('mfo.cluster.show', ['slug' => $company['slug'], 'cluster' => $item['slug']]) }}" class="ring-focus rounded-lg transition hover:text-ink">
                                                    {{ $item['title'] }}
                                                </a>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                        </section>
                    </article>
                </div>
            </section>
        </div>
    </section>
@endsection
