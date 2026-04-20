@extends('layouts.app')

@section('title', 'Страницы | Админка HelpZaim')
@section('robots', 'noindex,nofollow')

@section('content')
    <section class="section-shell pb-24 pt-10 sm:pb-28 sm:pt-14">
        <div class="mx-auto max-w-6xl space-y-8">
            @include('admin.partials.nav', ['title' => 'Страницы сайта'])
            @include('admin.partials.flash')

            <div class="overflow-hidden rounded-[1.75rem] border border-slate-200/80 bg-white/92 shadow-card-sm">
                <div class="overflow-x-auto">
                    <table class="min-w-full text-left text-sm text-slate-600">
                        <thead class="border-b border-slate-200/80 bg-slate-50/90 text-[0.72rem] font-semibold uppercase tracking-[0.18em] text-slate-400">
                            <tr>
                                <th class="px-5 py-4">Страница</th>
                                <th class="px-5 py-4">URL</th>
                                <th class="px-5 py-4"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($pages as $page)
                                <tr class="border-b border-slate-100 last:border-b-0">
                                    <td class="px-5 py-4 font-semibold text-ink">{{ $page['label'] }}</td>
                                    <td class="px-5 py-4 font-mono text-xs text-slate-500">{{ $page['public_url'] }}</td>
                                    <td class="px-5 py-4">
                                        <div class="flex flex-wrap justify-end gap-2">
                                            <x-button href="{{ $page['public_url'] }}" variant="secondary" size="sm" target="_blank" rel="noopener noreferrer">Открыть сайт</x-button>
                                            <x-button href="{{ route('admin.pages.edit', ['page' => $page['key']]) }}" variant="secondary" size="sm">Настроить</x-button>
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
