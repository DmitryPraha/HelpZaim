@props([
    'page' => [],
    'serviceOptions' => [],
])

@php
    $serviceKey = $page['lead']['service_key'] ?? null;

    $caseExample = match ($serviceKey) {
        'mortgage_insurance' => [
            'title' => 'Реальный пример',
            'lead' => 'Ипотека. По одному заявлению вернули 849 933 ₽. Стоимость работы 38 500 ₽.',
            'text' => 'Там была не одна сумма, а целый набор услуг внутри договора: основная страховка и ещё несколько отдельных блоков. Сработало не чудо, а аккуратный разбор всего пакета и сборка одного общего результата.',
        ],
        'credit_insurance' => [
            'title' => 'Обычная история по кредиту',
            'lead' => 'Страховка была подключена вместе с кредитом. После просмотра документов стало понятно, как запускать возврат без гадания.',
            'text' => 'Такие истории редко решаются одной фразой “верните деньги”. Сначала важно понять, как оформлено согласие и кто получатель.',
        ],
        default => [
            'title' => 'Пример по МФО',
            'lead' => 'По займу сверху было 4 990 ₽ дополнительных услуг. Деньги удалось вернуть.',
            'text' => 'До просмотра документов человек вообще не понимал, что это отдельная услуга, а не часть общего платежа по займу.',
        ],
    };
@endphp

<section class="section-shell pb-24 pt-10 sm:pb-28 sm:pt-14">
    <div class="page-stream">
        <section class="page-column-wide">
            <div class="max-w-4xl space-y-7">
                <p class="eyebrow">{{ $page['hero']['eyebrow'] ?? '' }}</p>
                <h1 class="balance text-[3rem] font-semibold text-ink sm:text-[3.7rem] lg:text-[4.3rem]">
                    {{ $page['hero']['title'] ?? '' }}
                </h1>
                <p class="page-lead">
                    {{ $page['hero']['description'] ?? '' }}
                </p>

                @if (! empty($page['hero']['points']))
                    <ul class="simple-list max-w-3xl">
                        @foreach ($page['hero']['points'] as $point)
                            <li>{{ $point }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </section>

        @if (! empty($page['situations'] ?? []))
            <section class="section-shell">
                <div class="page-column">
                    <div class="section-head">
                        <p class="eyebrow">{{ $page['situations_eyebrow'] ?? 'Когда обычно начинают разбираться' }}</p>
                        <h2 class="section-title">{{ $page['situations_title'] ?? 'С чем чаще всего приходят' }}</h2>
                    </div>

                    <div class="line-list mt-10">
                        @foreach (($page['situations'] ?? []) as $situation)
                            <div class="line-item">
                                <p class="line-item-title">{{ $situation['title'] ?? '' }}</p>
                                <p class="line-item-copy">{{ $situation['description'] ?? '' }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>
        @endif

        <section class="section-shell">
            <div class="page-column">
                <div class="section-head">
                    <p class="eyebrow">Реальный пример</p>
                    <h2 class="section-title">{{ $caseExample['title'] }}</h2>
                </div>

                <div class="text-stream mt-10 max-w-3xl text-[1.06rem] leading-8 text-slate-700 sm:text-[1.12rem]">
                    <p class="font-semibold text-ink">{{ $caseExample['lead'] }}</p>
                    <p>{{ $caseExample['text'] }}</p>
                </div>
            </div>
        </section>

        @if (! empty($page['signals'] ?? []))
            <section class="section-shell">
                <div class="page-column">
                    <div class="section-head">
                        <p class="eyebrow">Что я смотрю в договоре</p>
                        <h2 class="section-title">Здесь важно не спорить на эмоциях, а увидеть саму схему</h2>
                    </div>

                    <ul class="simple-list mt-10">
                        @foreach (($page['signals'] ?? []) as $signal)
                            <li>{{ $signal }}</li>
                        @endforeach
                    </ul>
                </div>
            </section>
        @endif

        <section class="section-shell">
            <div class="page-column">
                <div class="section-head">
                    <p class="eyebrow">{{ $page['documents_title'] ?? 'Что прислать на проверку' }}</p>
                    <h2 class="section-title">{{ $page['analysis_title'] ?? 'Почему сначала нужен анализ документов' }}</h2>
                    <p class="section-copy">{{ $page['analysis_description'] ?? '' }}</p>
                </div>

                @if (! empty($page['documents'] ?? []))
                    <div class="text-stream mt-10">
                        <p class="text-[1.12rem] font-semibold leading-8 text-ink">{{ $page['documents_title'] ?? 'Что прислать на проверку' }}</p>
                        <ul class="simple-list">
                            @foreach (($page['documents'] ?? []) as $document)
                                <li>{{ $document }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if (! empty($page['analysis_items'] ?? []))
                    <div class="simple-divider mt-10">
                        <p class="text-[1.12rem] font-semibold leading-8 text-ink">Почему это важно</p>
                        <ul class="simple-list mt-5">
                            @foreach (($page['analysis_items'] ?? []) as $item)
                                <li>{{ $item }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
        </section>

        <section id="process" class="section-shell">
            <div class="page-column">
                <div class="section-head">
                    <p class="eyebrow">Как проходит работа</p>
                    <h2 class="section-title">Здесь лучше идти от документов, а не от эмоций</h2>
                </div>

                <div class="mt-10">
                    @include('partials.public-process-grid', ['steps' => $page['process'] ?? []])
                </div>
            </div>
        </section>

        @if (! empty($page['trust'] ?? []))
            <section class="section-shell">
                <div class="page-column">
                    <div class="section-head">
                        <p class="eyebrow">Что важно понимать</p>
                        <h2 class="section-title">Тут нет магии. Есть только аккуратный разбор.</h2>
                    </div>

                    <div class="line-list mt-10">
                        @foreach (($page['trust'] ?? []) as $item)
                            <div class="line-item">
                                <p class="line-item-title">{{ $item['title'] ?? '' }}</p>
                                <p class="line-item-copy">{{ $item['description'] ?? '' }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>
        @endif

        <section id="faq" class="section-shell">
            <div class="page-column">
                <div class="section-head">
                    <p class="eyebrow">FAQ</p>
                    <h2 class="section-title">Что обычно спрашивают в первую очередь</h2>
                </div>

                <div class="mt-10">
                    @include('partials.public-faq-stack', ['items' => $page['faq'] ?? []])
                </div>
            </div>
        </section>

        <section class="section-shell">
            <div class="page-column">
                <div class="section-head">
                    <p class="eyebrow">Следующий шаг</p>
                    <h2 class="section-title">{{ $page['final']['title'] ?? '' }}</h2>
                    <p class="section-copy">{{ $page['final']['description'] ?? '' }}</p>
                </div>

                <div class="simple-divider mt-12">
                    @include('partials.public-qualification-form', [
                        'id' => 'lead-start',
                        'title' => 'Скиньте документы, и я скажу, есть ли смысл вообще этим заниматься',
                        'description' => 'Если точную сумму пока не знаете, это нормально. Особенно по МФО это часто становится ясно только после просмотра договора и списаний.',
                        'submitLabel' => $page['lead']['submit'] ?? 'Проверить возможность возврата',
                        'serviceOptions' => $serviceOptions,
                        'fixedServiceKey' => $page['lead']['service_key'] ?? null,
                        'sourcePage' => url()->current(),
                    ])
                </div>
            </div>
        </section>
    </div>
</section>
