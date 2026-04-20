@extends('layouts.app')

@section('title', 'Пользовательское соглашение | HelpZaim')
@section('description', 'Условия использования сервиса HelpZaim для предварительного анализа договора и оценки суммы возврата.')

@section('content')
    <section class="pb-16 pt-8 sm:pb-20 sm:pt-10 lg:pb-24">
        <x-container size="md" class="space-y-6">
            <div class="workspace-shell px-6 py-7 sm:px-8">
                <div class="space-y-3">
                    <x-badge tone="accent">Соглашение</x-badge>
                    <h1 class="balance text-4xl font-semibold leading-tight sm:text-5xl">Пользовательское соглашение</h1>
                    <p class="max-w-3xl text-lg leading-8 text-slate-600">
                        Сервис помогает предварительно оценить договор и возможную сумму возврата, но не заменяет индивидуальную юридическую консультацию.
                    </p>
                </div>
            </div>

            <x-card level="3" class="space-y-5">
                <h2 class="text-2xl font-semibold text-ink">Что делает сервис</h2>
                <ul class="grid gap-3 text-sm leading-7 text-slate-600">
                    <li>Принимает файл договора и запускает автоматический анализ.</li>
                    <li>Показывает предварительную сумму и найденные признаки страховок или дополнительных услуг.</li>
                    <li>Если сумма не находится автоматически, предлагает mini-test и связь для ручной проверки.</li>
                </ul>
            </x-card>

            <x-card level="2" class="space-y-5">
                <h2 class="text-2xl font-semibold text-ink">Ограничения ответственности</h2>
                <ul class="grid gap-3 text-sm leading-7 text-slate-600">
                    <li>Сервис не гарантирует исход спора с МФО, страховщиком или партнёром.</li>
                    <li>Автоматический результат носит предварительный характер и может требовать ручной проверки.</li>
                    <li>Решение о дальнейших действиях принимается только после отдельной консультации.</li>
                </ul>
            </x-card>

            <x-alert tone="warning" title="Юридическая рамка">
                Предварительная оценка строится автоматически по загруженным файлам.
                Для сложных или нетиповых случаев нужна персональная ручная проверка.
            </x-alert>

            <div class="flex flex-wrap gap-3 pt-2">
                <x-button href="{{ route('privacy') }}" variant="secondary">Политика конфиденциальности</x-button>
                <x-button href="{{ route('check.index') }}">Перейти к проверке договора</x-button>
            </div>
        </x-container>
    </section>
@endsection
