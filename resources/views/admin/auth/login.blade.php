@extends('layouts.app')

@section('title', 'Вход в админку | HelpZaim')
@section('robots', 'noindex,nofollow')

@section('content')
    <section class="section-shell pb-24 pt-10 sm:pb-28 sm:pt-14">
        <div class="mx-auto max-w-xl space-y-8">
            <div class="rounded-[2rem] border border-slate-200/80 bg-white/92 px-6 py-8 shadow-card-sm sm:px-8">
                <div class="space-y-3">
                    <p class="text-[0.76rem] font-semibold uppercase tracking-[0.2em] text-slate-400">Админка</p>
                    <h1 class="text-[2rem] font-semibold tracking-[-0.04em] text-ink sm:text-[2.4rem]">Вход для администратора</h1>
                    <p class="text-[1rem] leading-7 text-slate-600">После входа можно будет редактировать блог, кейсы и добавлять несколько фото к каждой записи.</p>
                </div>

                <form method="POST" action="{{ route('admin.login.store') }}" class="mt-8 space-y-5">
                    @csrf

                    <x-input name="email" type="email" label="Почта" autocomplete="username" required />
                    <x-input name="password" type="password" label="Пароль" autocomplete="current-password" required />

                    <label class="flex items-center gap-3 text-sm text-slate-600">
                        <input type="checkbox" name="remember" value="1" class="rounded border-slate-300">
                        <span>Запомнить вход на этом устройстве</span>
                    </label>

                    <x-button type="submit" size="lg" class="w-full">Войти в админку</x-button>
                </form>
            </div>
        </div>
    </section>
@endsection
