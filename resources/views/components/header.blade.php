@php
    $isProductFlow = request()->routeIs('upload.*');
    $isHome = request()->routeIs('home');
    $analysisHref = $isHome ? '#hero-upload' : route('check.index');
    $casesHref = route('cases.index');
    $blogHref = route('blog.index');
    $contactsHref = $isHome ? '#contacts' : route('contact');
    $checkHref = route('check.index');
    $homeTelegramHref = $isHome ? '#contact' : route('contact');
    $showPopularArticles = ! request()->routeIs('blog.show')
        && ! request()->routeIs('blog.hub.show')
        && ! request()->routeIs('blog.cluster.show')
        && ! request()->routeIs('cases.*');
    $popularArticles = $showPopularArticles ? app(\App\Services\ArticleCatalogService::class)->headerPopular() : [];
@endphp

<header class="topbar">
    <div class="section-shell">
        <div class="nav glass">
            <a href="{{ route('home') }}" class="ring-focus brand min-w-0 rounded-2xl">
                <span class="brand-badge">H</span>
                @if ($isHome)
                    <span class="brand-home-copy">
                        <span class="brand-home-title">{{ config('app.name', 'HelpZaim') }}</span>
                        <span class="brand-home-subtitle">Проверка договоров</span>
                    </span>
                @else
                    <span>{{ config('app.name', 'HelpZaim') }}</span>
                @endif
            </a>

            @if ($isProductFlow)
                <div class="ml-auto flex items-center gap-3">
                    <a href="{{ route('home') }}" class="ring-focus btn-ghost hidden sm:inline-flex">
                        На главную
                    </a>
                </div>
            @elseif ($isHome)
                <nav class="nav-links home-nav-links hidden md:flex" aria-label="Основная навигация">
                    <a href="#cases" class="ring-focus">Кейсы</a>
                    <a href="{{ $homeTelegramHref }}" class="ring-focus">Telegram</a>
                </nav>
            @else
                <nav class="nav-links hidden lg:flex" aria-label="Основная навигация">
                    <a href="{{ $analysisHref }}" class="ring-focus">Как работает</a>
                    <a href="{{ $casesHref }}" class="ring-focus">Кейсы</a>
                    <a href="{{ $blogHref }}" class="ring-focus">Блог</a>
                    <a href="{{ $contactsHref }}" class="ring-focus">Контакты</a>
                </nav>

                @if ($popularArticles !== [])
                    <nav class="header-popular-links hidden xl:flex" aria-label="Популярные статьи">
                        @foreach ($popularArticles as $article)
                            <a href="{{ route('blog.show', ['slug' => $article['slug']]) }}" class="ring-focus">{{ $article['title'] }}</a>
                        @endforeach
                    </nav>
                @endif

                <div class="ml-auto flex items-center gap-3">
                    <x-button href="{{ $checkHref }}" size="sm" class="header-primary-cta">
                        Проверить договор
                    </x-button>

                    <button
                        type="button"
                        class="ring-focus btn-ghost mobile-menu-toggle lg:hidden"
                        aria-expanded="false"
                        aria-controls="mobile-navigation"
                        onclick="const expanded=this.getAttribute('aria-expanded')==='true'; const panel=document.getElementById('mobile-navigation'); this.setAttribute('aria-expanded', String(!expanded)); panel.classList.toggle('hidden', expanded); panel.classList.toggle('block', !expanded);"
                    >
                        Меню
                    </button>
                </div>
            @endif
        </div>

        <div id="mobile-navigation" class="@if($isProductFlow || $isHome) hidden @else hidden @endif mobile-nav-panel lg:hidden">
            <nav class="grid gap-2" aria-label="Мобильная навигация">
                @if ($isHome)
                    <a href="#cases" class="ring-focus">Кейсы</a>
                    <a href="{{ $homeTelegramHref }}" class="ring-focus">Telegram</a>
                @else
                    <a href="{{ $analysisHref }}" class="ring-focus">Как работает</a>
                    <a href="{{ $casesHref }}" class="ring-focus">Кейсы</a>
                    <a href="{{ $blogHref }}" class="ring-focus">Блог</a>
                    <a href="{{ $contactsHref }}" class="ring-focus">Контакты</a>
                    <a href="{{ $checkHref }}" class="ring-focus">Проверить договор</a>
                @endif
            </nav>

            @if (! $isHome && $popularArticles !== [])
                <div class="mobile-nav-popular">
                    <p class="mobile-nav-popular-label">Популярное</p>
                    <div class="grid gap-2">
                        @foreach ($popularArticles as $article)
                            <a href="{{ route('blog.show', ['slug' => $article['slug']]) }}" class="ring-focus">{{ $article['title'] }}</a>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>
</header>
