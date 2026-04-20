@extends('layouts.app')

@section('title', 'Статьи | Админка HelpZaim')
@section('robots', 'noindex,nofollow')

@section('content')
    <section class="section-shell pb-24 pt-10 sm:pb-28 sm:pt-14">
        <div class="mx-auto max-w-6xl space-y-8">
            @include('admin.partials.nav', ['title' => 'Статьи блога'])
            @include('admin.partials.flash')

            <div class="flex flex-wrap justify-end gap-3">
                <x-button href="{{ route('admin.articles.create') }}">Добавить статью</x-button>
            </div>

            <div class="overflow-hidden rounded-[1.75rem] border border-slate-200/80 bg-white/92 shadow-card-sm">
                <div class="overflow-x-auto">
                    <table class="min-w-full text-left text-sm text-slate-600">
                        <thead class="border-b border-slate-200/80 bg-slate-50/90 text-[0.72rem] font-semibold uppercase tracking-[0.18em] text-slate-400">
                            <tr>
                                <th class="px-5 py-4">Заголовок</th>
                                <th class="px-5 py-4">Slug</th>
                                <th class="px-5 py-4">Статус</th>
                                <th class="px-5 py-4">Источник</th>
                                <th class="px-5 py-4">Фото</th>
                                <th class="px-5 py-4"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($articles as $article)
                                <tr class="border-b border-slate-100 last:border-b-0">
                                    <td class="px-5 py-4">
                                        <div class="space-y-1">
                                            <p class="font-semibold text-ink">{{ $article['title'] }}</p>
                                            <p class="text-xs text-slate-400">{{ $article['category'] }} · {{ $article['cluster'] }}</p>
                                        </div>
                                    </td>
                                    <td class="px-5 py-4 font-mono text-xs text-slate-500">{{ $article['slug'] }}</td>
                                    <td class="px-5 py-4">
                                        <span class="inline-flex rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">
                                            {{ $article['status'] === 'hidden' ? 'Скрыта' : 'Опубликована' }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-4 text-xs uppercase tracking-[0.14em] text-slate-400">{{ $article['source'] === 'admin' ? 'Админка' : 'Каталог' }}</td>
                                    <td class="px-5 py-4">{{ $article['images_count'] }}</td>
                                    <td class="px-5 py-4">
                                        <div class="flex flex-wrap justify-end gap-2">
                                            <x-button href="{{ route('admin.articles.preview', ['slug' => $article['slug']]) }}" variant="secondary" size="sm" target="_blank" rel="noopener noreferrer">Предпросмотр</x-button>
                                            <x-button href="{{ route('admin.articles.edit', ['slug' => $article['slug']]) }}" variant="secondary" size="sm">Редактировать</x-button>
                                            <form method="POST" action="{{ route('admin.articles.destroy', ['slug' => $article['slug']]) }}" onsubmit="return confirm('Скрыть эту статью с сайта?')">
                                                @csrf
                                                @method('DELETE')
                                                <x-button type="submit" variant="secondary" size="sm">Удалить</x-button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>
@endsection
