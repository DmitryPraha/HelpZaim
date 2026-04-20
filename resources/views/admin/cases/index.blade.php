@extends('layouts.app')

@section('title', 'Кейсы | Админка HelpZaim')
@section('robots', 'noindex,nofollow')

@section('content')
    <section class="section-shell pb-24 pt-10 sm:pb-28 sm:pt-14">
        <div class="mx-auto max-w-6xl space-y-8">
            @include('admin.partials.nav', ['title' => 'Кейсы'])
            @include('admin.partials.flash')

            <div class="flex flex-wrap justify-end gap-3">
                <x-button href="{{ route('admin.cases.create') }}">Добавить кейс</x-button>
            </div>

            <div class="overflow-hidden rounded-[1.75rem] border border-slate-200/80 bg-white/92 shadow-card-sm">
                <div class="overflow-x-auto">
                    <table class="min-w-full text-left text-sm text-slate-600">
                        <thead class="border-b border-slate-200/80 bg-slate-50/90 text-[0.72rem] font-semibold uppercase tracking-[0.18em] text-slate-400">
                            <tr>
                                <th class="px-5 py-4">Кейс</th>
                                <th class="px-5 py-4">Slug</th>
                                <th class="px-5 py-4">Сумма</th>
                                <th class="px-5 py-4">Статус</th>
                                <th class="px-5 py-4">Источник</th>
                                <th class="px-5 py-4">Фото</th>
                                <th class="px-5 py-4"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($cases as $case)
                                <tr class="border-b border-slate-100 last:border-b-0">
                                    <td class="px-5 py-4">
                                        <div class="space-y-1">
                                            <p class="font-semibold text-ink">{{ $case['title'] }}</p>
                                            <p class="text-xs text-slate-400">{{ $case['brand'] }}</p>
                                        </div>
                                    </td>
                                    <td class="px-5 py-4 font-mono text-xs text-slate-500">{{ $case['slug'] }}</td>
                                    <td class="px-5 py-4 font-semibold text-ink">{{ $case['amount'] }}</td>
                                    <td class="px-5 py-4">
                                        <span class="inline-flex rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold uppercase tracking-[0.12em] text-slate-500">
                                            {{ $case['status'] === 'hidden' ? 'Скрыт' : 'Опубликован' }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-4 text-xs uppercase tracking-[0.14em] text-slate-400">{{ $case['source'] === 'admin' ? 'Админка' : 'Каталог' }}</td>
                                    <td class="px-5 py-4">{{ $case['images_count'] }}</td>
                                    <td class="px-5 py-4">
                                        <div class="flex flex-wrap justify-end gap-2">
                                            <x-button href="{{ route('admin.cases.preview', ['slug' => $case['slug']]) }}" variant="secondary" size="sm" target="_blank" rel="noopener noreferrer">Предпросмотр</x-button>
                                            <x-button href="{{ route('admin.cases.edit', ['slug' => $case['slug']]) }}" variant="secondary" size="sm">Редактировать</x-button>
                                            <form method="POST" action="{{ route('admin.cases.destroy', ['slug' => $case['slug']]) }}" onsubmit="return confirm('Скрыть этот кейс с сайта?')">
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
