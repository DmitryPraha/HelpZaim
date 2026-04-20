@props([
    'id' => 'lead-start',
    'title' => 'Пришлите договор — скажу, есть ли смысл и сколько реально можно вернуть',
    'description' => 'Если точную сумму не знаете — это нормально. Особенно по МФО её часто видно только после просмотра договора, приложений и списаний.',
    'submitLabel' => 'Посчитать сумму возврата',
    'serviceOptions' => [],
    'fixedServiceKey' => null,
    'sourcePage' => null,
    'showBlogLink' => true,
])

@php
    $viewErrors = $errors ?? new \Illuminate\Support\ViewErrorBag();
    $query = request()->query();
    $selectValue = is_string($fixedServiceKey) && $fixedServiceKey !== '' ? $fixedServiceKey : old('service', $query['service'] ?? null);
    $serviceLabel = is_string($fixedServiceKey) && isset($serviceOptions[$fixedServiceKey])
        ? $serviceOptions[$fixedServiceKey]
        : null;
    $isMfoFlow = ($fixedServiceKey === 'mfo_overpayment') || ($selectValue === 'mfo_overpayment');
    $amountLabel = $isMfoFlow ? 'Сумма переплаты или услуг, если знаете' : 'Сумма страховки или переплаты, если знаете';
    $amountPlaceholder = $isMfoFlow ? 'Можно оставить пустым, если пока непонятно' : 'Например, 18 500 ₽ или 820 000 ₽';
    $amountHint = $isMfoFlow
        ? 'По МФО сумму часто получается понять только после договора, приложений и выписки.'
        : 'Если точная сумма пока неизвестна, это не мешает начать.';
    $contactHint = 'Оставьте тот контакт, по которому удобно быстро ответить.';
    $returnTo = url()->current().'#'.$id;
@endphp

<section id="{{ $id }}" class="form-stack max-w-3xl">
    <div class="space-y-3">
        <p class="eyebrow">Предварительная проверка</p>
        <h2 class="section-title">{{ $title }}</h2>
        <p class="section-copy">{{ $description }}</p>
    </div>

    @if (session('lead_request_submitted'))
        <x-alert tone="success" title="Заявка отправлена">
            Получила ваш запрос. Если по этому кейсу есть ещё файлы, их можно дослать следующим сообщением.
        </x-alert>
    @endif

    <form method="POST" action="{{ route('lead-request.store') }}" enctype="multipart/form-data" class="form-stack" novalidate>
        @csrf

        <input type="hidden" name="form_started_at" value="{{ old('form_started_at', now()->timestamp) }}">
        <input type="hidden" name="return_to" value="{{ old('return_to', $returnTo) }}">

        <div class="hidden" aria-hidden="true">
            <label for="{{ $id }}-website">Website</label>
            <input id="{{ $id }}-website" name="website" type="text" tabindex="-1" autocomplete="off" value="{{ old('website') }}">
        </div>

        @if ($fixedServiceKey && $serviceLabel)
            <input type="hidden" name="service" value="{{ $fixedServiceKey }}">
            <p class="text-sm leading-7 text-slate-500">{{ $serviceLabel }}</p>
        @else
            <div class="space-y-2">
                <label for="{{ $id }}-service" class="text-sm font-semibold text-ink">Вид услуги</label>
                <select
                    id="{{ $id }}-service"
                    name="service"
                    class="ring-focus h-12 w-full border-b {{ $viewErrors->has('service') ? 'border-rose-400' : 'border-slate-300' }} bg-transparent px-0 text-[17px] text-ink"
                >
                    <option value="">Выберите направление</option>
                    @foreach ($serviceOptions as $key => $label)
                        <option value="{{ $key }}" @selected($selectValue === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                @if ($viewErrors->has('service'))
                    <p class="text-sm leading-6 text-rose-700">{{ $viewErrors->first('service') }}</p>
                @endif
            </div>
        @endif

        <x-input
            name="amount"
            :label="$amountLabel"
            :value="$query['amount'] ?? null"
            :placeholder="$amountPlaceholder"
            :hint="$amountHint"
        />

        <x-input
            name="contact"
            label="Telegram или e-mail"
            :value="$query['contact'] ?? null"
            placeholder="@vozvratmfo или ваш e-mail"
            :hint="$contactHint"
        />

        <x-input
            name="comment"
            label="Коротко о ситуации"
            :value="$query['comment'] ?? null"
            placeholder="Например: по займу сверху списали услуги, или по кредиту появилась страховка, которую хочу проверить"
            hint="Не нужно писать длинную историю. Достаточно пары строк по сути."
            as="textarea"
            rows="4"
        />

        <div class="space-y-2">
            <label for="{{ $id }}-attachment" class="text-sm font-semibold text-ink">Договор, полис, выписка или скрин списания</label>
            <input
                id="{{ $id }}-attachment"
                name="attachment"
                type="file"
                accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"
                class="ring-focus block w-full text-sm text-ink file:mr-4 file:rounded-full file:border-0 file:bg-slate-100 file:px-4 file:py-2.5 file:text-sm file:font-semibold file:text-ink hover:file:bg-slate-200"
            >
            <p class="text-sm leading-7 text-slate-500">Если файл под рукой, лучше приложить сразу. Если нет, можно отправить только контакт и описание ситуации.</p>
            @if ($viewErrors->has('attachment'))
                <p class="text-sm leading-6 text-rose-700">{{ $viewErrors->first('attachment') }}</p>
            @endif
        </div>

        @if (is_string($sourcePage) && $sourcePage !== '')
            <input type="hidden" name="source_page" value="{{ old('source_page', $sourcePage) }}">
        @endif

        <div class="flex flex-wrap items-center gap-5">
            <x-button type="submit" size="sm">{{ $submitLabel }}</x-button>
            @if ($showBlogLink)
                <x-button href="{{ route('blog.index') }}" variant="secondary" size="sm">Открыть блог</x-button>
            @endif
        </div>

        <p class="text-sm leading-7 text-slate-500">
            После заявки обычно уже понятно, чего не хватает: договора, полиса, заявления, чека, выписки или второго файла по одному кейсу.
        </p>
    </form>
</section>
