@extends('layouts.app')

@section('title', 'Политика конфиденциальности | HelpZaim')
@section('description', 'Как HelpZaim обрабатывает персональные данные для анализа договора и подготовки заявления.')

@section('content')
    <section class="pb-16 pt-8 sm:pb-20 sm:pt-10 lg:pb-24">
        <x-container size="md" class="space-y-6">
            <div class="workspace-shell px-6 py-7 sm:px-8">
                <div class="space-y-3">
                    <x-badge tone="accent">Данные</x-badge>
                    <h1 class="balance text-4xl font-semibold leading-tight sm:text-5xl">Политика обработки персональных данных</h1>
                    <p class="max-w-3xl text-lg leading-8 text-slate-600">
                        Документы используются для анализа договора и подготовки заявления. Храним только то, что нужно для результата.
                    </p>
                </div>
            </div>

            <x-card level="3" class="space-y-5">
                <h2 class="text-2xl font-semibold text-ink">Какие данные обрабатываются</h2>
                <ul class="grid gap-3 text-sm leading-7 text-slate-600">
                    <li>Файл договора.</li>
                    <li>Данные, которые пользователь подтверждает на этапе проверки.</li>
                    <li>Технические события безопасности (anti-abuse, аудит, лимиты).</li>
                </ul>
            </x-card>

            <x-card level="2" class="space-y-5">
                <h2 class="text-2xl font-semibold text-ink">Цели обработки</h2>
                <ul class="grid gap-3 text-sm leading-7 text-slate-600">
                    <li>Распознать текст договора и извлечь ключевые реквизиты.</li>
                    <li>Определить дополнительные услуги и подготовить проект заявления.</li>
                    <li>Обеспечить защиту сервиса от abuse- и bot-активности.</li>
                </ul>
            </x-card>

            <x-alert tone="info" title="Сроки хранения">
                Исходные документы и промежуточные payload удаляются автоматически по retention-политике.
                Полные тексты и чувствительные поля не сохраняются дольше необходимого для формирования результата.
            </x-alert>

            <div class="flex flex-wrap gap-3 pt-2">
                <x-button href="{{ route('terms') }}" variant="secondary">Пользовательское соглашение</x-button>
                <x-button href="{{ route('contact') }}" variant="tertiary">Связаться с поддержкой</x-button>
            </div>
        </x-container>
    </section>
@endsection
