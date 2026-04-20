@extends('layouts.app')

@section('title', 'Первый администратор | HelpZaim')
@section('robots', 'noindex,nofollow')

@section('content')
    <section class="section-shell pb-24 pt-10 sm:pb-28 sm:pt-14">
        <div class="mx-auto max-w-xl space-y-8">
            <div class="rounded-[2rem] border border-slate-200/80 bg-white/92 px-6 py-8 shadow-card-sm sm:px-8">
                <div class="space-y-3">
                    <p class="text-[0.76rem] font-semibold uppercase tracking-[0.2em] text-slate-400">Первый запуск</p>
                    <h1 class="text-[2rem] font-semibold tracking-[-0.04em] text-ink sm:text-[2.4rem]">Создать администратора</h1>
                    <p class="text-[1rem] leading-7 text-slate-600">
                        Настройте первую учётную запись, чтобы управлять статьями, кейсами и фотографиями.
                        @if ($ownerEmail !== '')
                            Для безопасности используйте почту <span class="font-semibold text-ink">{{ $ownerEmail }}</span>.
                        @endif
                    </p>
                </div>

                <form method="POST" action="{{ route('admin.setup.store') }}" class="mt-8 space-y-5">
                    @csrf

                    <x-input name="name" label="Имя" required />
                    <x-input name="email" type="email" label="Почта" value="{{ $ownerEmail }}" required />
                    <x-input name="password" type="password" label="Пароль" required />
                    <x-input name="password_confirmation" type="password" label="Повторите пароль" required />

                    <x-button type="submit" size="lg" class="w-full">Создать администратора</x-button>
                </form>
            </div>
        </div>
    </section>
@endsection
