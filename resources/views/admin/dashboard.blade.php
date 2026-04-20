@extends('layouts.app')

@section('title', 'Админка | HelpZaim')
@section('robots', 'noindex,nofollow')

@section('content')
    <section class="section-shell pb-24 pt-10 sm:pb-28 sm:pt-14">
        <div class="mx-auto max-w-6xl space-y-8">
            @include('admin.partials.nav', ['title' => 'Обзор контента'])
            @include('admin.partials.flash')

            <div class="grid gap-5 md:grid-cols-2 xl:grid-cols-4">
                <article class="rounded-[1.5rem] border border-slate-200/80 bg-white/90 p-5 shadow-card-sm">
                    <p class="text-sm font-semibold uppercase tracking-[0.18em] text-slate-400">Публичный блог</p>
                    <p class="mt-4 text-[2rem] font-semibold tracking-[-0.04em] text-ink">{{ $articleCount }}</p>
                    <p class="mt-2 text-sm leading-6 text-slate-600">Статей уже видно на сайте.</p>
                </article>

                <article class="rounded-[1.5rem] border border-slate-200/80 bg-white/90 p-5 shadow-card-sm">
                    <p class="text-sm font-semibold uppercase tracking-[0.18em] text-slate-400">Публичные кейсы</p>
                    <p class="mt-4 text-[2rem] font-semibold tracking-[-0.04em] text-ink">{{ $caseCount }}</p>
                    <p class="mt-2 text-sm leading-6 text-slate-600">Кейсов уже видно на сайте.</p>
                </article>

                <article class="rounded-[1.5rem] border border-slate-200/80 bg-white/90 p-5 shadow-card-sm">
                    <p class="text-sm font-semibold uppercase tracking-[0.18em] text-slate-400">Управляемые статьи</p>
                    <p class="mt-4 text-[2rem] font-semibold tracking-[-0.04em] text-ink">{{ $managedArticleCount }}</p>
                    <p class="mt-2 text-sm leading-6 text-slate-600">Записей лежит в базе и редактируется через админку.</p>
                </article>

                <article class="rounded-[1.5rem] border border-slate-200/80 bg-white/90 p-5 shadow-card-sm">
                    <p class="text-sm font-semibold uppercase tracking-[0.18em] text-slate-400">Управляемые кейсы</p>
                    <p class="mt-4 text-[2rem] font-semibold tracking-[-0.04em] text-ink">{{ $managedCaseCount }}</p>
                    <p class="mt-2 text-sm leading-6 text-slate-600">Можно редактировать тексты, суммы и сразу прикладывать несколько фото.</p>
                </article>
            </div>

            <div class="grid gap-5 lg:grid-cols-2">
                <article class="rounded-[1.75rem] border border-slate-200/80 bg-white/92 p-6 shadow-card-sm">
                    <h2 class="text-[1.35rem] font-semibold tracking-[-0.03em] text-ink">Блог</h2>
                    <p class="mt-3 text-[1rem] leading-7 text-slate-600">Создавайте новые статьи, редактируйте старые SEO-страницы и прикладывайте несколько изображений с подписью, компанией и датой.</p>
                    <div class="mt-6 flex flex-wrap gap-3">
                        <x-button href="{{ route('admin.articles.index') }}">Открыть статьи</x-button>
                        <x-button href="{{ route('admin.articles.create') }}" variant="secondary">Новая статья</x-button>
                    </div>
                </article>

                <article class="rounded-[1.75rem] border border-slate-200/80 bg-white/92 p-6 shadow-card-sm">
                    <h2 class="text-[1.35rem] font-semibold tracking-[-0.03em] text-ink">Кейсы</h2>
                    <p class="mt-3 text-[1rem] leading-7 text-slate-600">Добавляйте кейсы возврата, суммы, этапы работы и несколько скринов, чтобы они сразу попадали в каталог и на отдельную страницу кейса.</p>
                    <div class="mt-6 flex flex-wrap gap-3">
                        <x-button href="{{ route('admin.cases.index') }}">Открыть кейсы</x-button>
                        <x-button href="{{ route('admin.cases.create') }}" variant="secondary">Новый кейс</x-button>
                    </div>
                </article>
            </div>

            <div class="grid gap-5 lg:grid-cols-1">
                <article class="rounded-[1.75rem] border border-slate-200/80 bg-white/92 p-6 shadow-card-sm">
                    <h2 class="text-[1.35rem] font-semibold tracking-[-0.03em] text-ink">Страницы и блоки</h2>
                    <p class="mt-3 text-[1rem] leading-7 text-slate-600">Для главных публичных страниц можно отдельно управлять составом блоков, их порядком и заголовками. С этого слоя уже подключён блог.</p>
                    <div class="mt-6 flex flex-wrap gap-3">
                        <x-button href="{{ route('admin.pages.index') }}">Открыть страницы</x-button>
                        <x-button href="{{ route('admin.pages.edit', ['page' => 'blog']) }}" variant="secondary">Настроить блог</x-button>
                    </div>
                </article>
            </div>
        </div>
    </section>
@endsection
