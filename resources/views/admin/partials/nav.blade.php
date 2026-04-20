<div class="flex flex-wrap items-center justify-between gap-4 rounded-[1.5rem] border border-slate-200/80 bg-white/90 px-5 py-4 shadow-card-sm">
    <div class="space-y-1">
        <p class="text-[0.72rem] font-semibold uppercase tracking-[0.18em] text-slate-400">Админ-панель</p>
        <h1 class="text-[1.35rem] font-semibold tracking-[-0.03em] text-ink sm:text-[1.55rem]">{{ $title }}</h1>
    </div>

    <nav class="flex flex-wrap items-center gap-3 text-sm font-medium text-slate-600">
        <a href="{{ route('admin.dashboard') }}" class="ring-focus rounded-full px-3 py-2 transition hover:bg-slate-100 hover:text-ink">Обзор</a>
        <a href="{{ route('admin.pages.index') }}" class="ring-focus rounded-full px-3 py-2 transition hover:bg-slate-100 hover:text-ink">Страницы</a>
        <a href="{{ route('admin.articles.index') }}" class="ring-focus rounded-full px-3 py-2 transition hover:bg-slate-100 hover:text-ink">Статьи</a>
        <a href="{{ route('admin.cases.index') }}" class="ring-focus rounded-full px-3 py-2 transition hover:bg-slate-100 hover:text-ink">Кейсы</a>

        <form method="POST" action="{{ route('admin.logout') }}">
            @csrf
            <button type="submit" class="ring-focus rounded-full px-3 py-2 transition hover:bg-slate-100 hover:text-ink">Выйти</button>
        </form>
    </nav>
</div>
