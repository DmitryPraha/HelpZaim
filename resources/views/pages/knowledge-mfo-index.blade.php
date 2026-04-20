@extends('layouts.app')

@section('title', 'Каталог МФО по официальному реестру ЦБ | HelpZaim')
@section('description', 'Каталог МФО на основе официального реестра Банка России: страницы компаний, договор, услуги, переплата, подписки, страховка и кейсы.')
@section('canonical', route('mfo.index'))
@section('og_type', 'website')

@push('structured-data')
    <script type="application/ld+json">
        {!! json_encode([
            '@'.'context' => 'https://schema.org',
            '@'.'type' => 'CollectionPage',
            'name' => 'Каталог МФО HelpZaim',
            'description' => 'Каталог МФО на основе официального реестра Банка России.',
            'url' => route('mfo.index'),
            'inLanguage' => 'ru-RU',
            'publisher' => [
                '@type' => 'Organization',
                'name' => 'HelpZaim',
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) !!}
    </script>
@endpush

@section('content')
    <section class="section-shell pb-24 pt-10 sm:pb-28 sm:pt-14">
        <div class="page-stream">
            <section class="page-column-wide">
                <div class="max-w-4xl space-y-7">
                    <p class="eyebrow">Каталог МФО</p>
                    <h1 class="balance text-[3rem] font-semibold text-ink sm:text-[3.7rem] lg:text-[4.3rem]">
                        Все МФО из официального реестра ЦБ
                    </h1>
                    <p class="page-lead">
                        Здесь собраны страницы по конкретным компаниям. Что смотреть в договоре, где обычно всплывают услуги, переплата, подписки и кому писать.
                    </p>
                    <p class="text-sm leading-7 text-slate-500">Сейчас в каталоге {{ count($companies) }} компаний.</p>
                </div>
            </section>

            <section class="section-shell">
                <div class="page-column-wide">
                    @if ($companies === [])
                        <p class="section-copy">Каталог пока пуст. Сначала нужно синхронизировать официальный XLSX-реестр ЦБ и сгенерировать data-файл.</p>
                    @else
                        <div class="line-list">
                            @foreach ($companies as $company)
                                <article class="@if (! $loop->first) simple-divider @endif space-y-3">
                                    <div class="editorial-meta">
                                        <span>{{ $company['type'] ?? 'МФО' }}</span>
                                        @if (! empty($company['domain']))
                                            <span>{{ $company['domain'] }}</span>
                                        @endif
                                        <span>{{ $company['updated_at'] }}</span>
                                    </div>

                                    <h2 class="line-item-title">
                                        <a href="{{ route('mfo.show', ['slug' => $company['slug']]) }}" class="ring-focus rounded-lg transition hover:text-slate-700">
                                            {{ $company['brand_name'] }}
                                        </a>
                                    </h2>

                                    @if (! empty($company['legal_name']))
                                        <p class="text-sm leading-7 text-slate-500">{{ $company['legal_name'] }}</p>
                                    @endif

                                    <p class="line-item-copy max-w-3xl">{{ $company['excerpt'] }}</p>
                                </article>
                            @endforeach
                        </div>
                    @endif
                </div>
            </section>
        </div>
    </section>
@endsection
