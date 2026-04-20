@php
    $isProductFlow = request()->routeIs('upload.*');
    $isHome = request()->routeIs('home');
    $isCaseStory = request()->routeIs('cases.show');
    $contactEmail = trim((string) config('security.owner.contact_email', ''));
    $contactTelegram = trim((string) config('security.owner.contact_telegram', ''));
    $telegramUrl = $contactTelegram !== ''
        ? (str_starts_with($contactTelegram, 'http') ? $contactTelegram : 'https://t.me/'.ltrim($contactTelegram, '@'))
        : null;
@endphp

<footer class="site-footer mt-20 sm:mt-24">
    <div class="section-shell pb-10 pt-4 sm:pb-14">
        @if ($isProductFlow)
            <div class="site-footer-card flex flex-col gap-3 text-sm text-slate-500 sm:flex-row sm:items-center sm:justify-between">
                <p>Документы и данные доступны только по приватной ссылке.</p>
                <div class="flex flex-wrap gap-4">
                    <a href="{{ route('privacy') }}" class="ring-focus transition hover:text-ink">Конфиденциальность</a>
                    <a href="{{ route('terms') }}" class="ring-focus transition hover:text-ink">Соглашение</a>
                    <a href="{{ route('contact') }}" class="ring-focus transition hover:text-ink">Контакты</a>
                </div>
            </div>
        @elseif ($isHome)
            <div class="site-footer-card site-footer-card--home">
                <div class="site-footer-home-copy">
                    <p class="site-footer-name">{{ config('app.name', 'HelpZaim') }}</p>
                    <p class="site-footer-text">Проверка договоров по займам, кредитам и страховкам</p>
                </div>

                <nav class="site-footer-home-nav" aria-label="Навигация по домашней странице">
                    <a href="#upload" class="ring-focus">Загрузить договор</a>
                    <a href="#test" class="ring-focus">Пройти тест</a>
                    <a href="#contact" class="ring-focus">Telegram</a>
                </nav>
            </div>
        @elseif ($isCaseStory)
            <div class="site-footer-card site-footer-card--home">
                <div class="site-footer-home-copy">
                    <p class="site-footer-name">{{ config('app.name', 'HelpZaim') }}</p>
                    <p class="site-footer-text">Кейсы, разборы договоров и проверка документов по займам, кредитам и страховкам.</p>
                </div>

                <nav class="site-footer-home-nav" aria-label="Навигация по кейсам">
                    <a href="{{ route('cases.index') }}" class="ring-focus">Кейсы</a>
                    <a href="{{ route('blog.index') }}" class="ring-focus">Блог</a>
                    <a href="{{ route('check.index') }}" class="ring-focus">Проверить договор</a>
                </nav>
            </div>
        @else
            <div class="site-footer-card site-footer-card--main">
                <div class="site-footer-top">
                    <div class="site-footer-brand">
                        <div class="site-footer-brand-copy">
                            <p class="site-footer-name">{{ config('app.name', 'HelpZaim') }}</p>
                            <p class="site-footer-text">
                                Загрузите договор или пройдите короткий тест. Если по документам есть смысл идти дальше, уже можно написать мне по вашему кейсу.
                            </p>
                        </div>

                        <div class="site-footer-actions">
                            <x-button href="{{ route('check.index') }}" variant="primary" size="lg">
                                Проверить договор
                            </x-button>

                            @if ($telegramUrl)
                                <x-button href="{{ $telegramUrl }}" variant="secondary" size="lg">
                                    Написать в Telegram
                                </x-button>
                            @endif
                        </div>
                    </div>

                    <nav class="site-footer-nav" aria-label="Навигация по сайту">
                        <a href="{{ route('check.index') }}" class="ring-focus">Проверка</a>
                        <a href="{{ route('cases.index') }}" class="ring-focus">Кейсы</a>
                        <a href="{{ route('blog.index') }}" class="ring-focus">Блог</a>
                        <a href="{{ route('mfo.index') }}" class="ring-focus">МФО</a>
                        <a href="{{ route('contact') }}" class="ring-focus">Контакты</a>
                    </nav>
                </div>

                <div class="site-footer-bottom">
                    <div class="site-footer-contact">
                        @if ($contactTelegram !== '')
                            <a href="{{ $telegramUrl }}" class="ring-focus">{{ $contactTelegram }}</a>
                        @elseif ($contactEmail !== '')
                            <span>{{ $contactEmail }}</span>
                        @endif
                    </div>

                    <div class="site-footer-legal">
                        <a href="{{ route('privacy') }}" class="ring-focus">Конфиденциальность</a>
                        <a href="{{ route('terms') }}" class="ring-focus">Соглашение</a>
                        @if ($telegramUrl)
                            <a href="{{ $telegramUrl }}" class="ring-focus">Telegram</a>
                        @endif
                    </div>
                </div>
            </div>
        @endif
    </div>
</footer>
