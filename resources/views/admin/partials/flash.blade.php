@if (session('status'))
    <div class="rounded-[1.25rem] border border-emerald-200 bg-emerald-50/90 px-4 py-3 text-sm leading-6 text-emerald-800">
        {{ session('status') }}
    </div>
@endif
