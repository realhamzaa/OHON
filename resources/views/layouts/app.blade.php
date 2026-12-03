<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#065f46">
    <title>@yield('title', 'OHON') - OHON</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen flex-col bg-slate-50 text-slate-900 antialiased">
    <header class="sticky top-0 z-40 bg-emerald-900 text-white shadow">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-3 px-4 py-2">
            <a href="{{ auth()->check() ? route('admin.dashboard') : url('/') }}" class="flex items-center gap-2 text-lg font-extrabold tracking-wide">
                <span class="grid h-8 w-8 place-items-center rounded-lg bg-white text-emerald-900">O</span> OHON
            </a>
            @auth
                @php($unread = \Illuminate\Support\Facades\DB::table('ohon_notifications')->where('user_id', auth()->id())->whereNull('read_at')->count())
                <div class="flex items-center gap-2">
                    <a href="{{ route('admin.notifications') }}" class="relative rounded-lg px-3 py-2 text-sm hover:bg-white/10" aria-label="الإشعارات">
                        الإشعارات
                        @if ($unread > 0)<span class="absolute -top-0.5 end-0 grid min-w-5 place-items-center rounded-full bg-amber-400 px-1 text-xs font-bold text-slate-900">{{ $unread }}</span>@endif
                    </a>
                    <form method="POST" action="{{ route('logout') }}" class="hidden md:block">@csrf<button class="btn btn-sm bg-white/10 text-white hover:bg-white/20">خروج</button></form>
                    <button type="button" id="menu-btn" class="rounded-lg px-3 py-2 text-sm font-semibold hover:bg-white/10 md:hidden" aria-expanded="false" aria-controls="nav">القائمة ☰</button>
                </div>
            @endauth
        </div>
        @auth
            <nav id="nav" class="hidden border-t border-white/10 md:block" aria-label="التنقل الرئيسي">
                <div class="mx-auto flex max-w-6xl flex-col gap-1 px-4 py-2 md:flex-row md:flex-wrap md:items-center">
                    @include('partials.nav')
                    <form method="POST" action="{{ route('logout') }}" class="mt-2 md:hidden">@csrf<button class="btn btn-sm w-full bg-white/10 text-white">خروج</button></form>
                </div>
            </nav>
        @endauth
    </header>

    <main class="mx-auto w-full @yield('width', 'max-w-2xl') flex-1 px-4 py-6 md:py-8">
        @if (session('ok'))
            <div class="mb-4 flex items-start justify-between gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-emerald-900" role="status">
                <span>✔ {{ session('ok') }}</span>
                <button type="button" class="text-emerald-700" onclick="this.parentElement.remove()" aria-label="إغلاق">✕</button>
            </div>
        @endif
        @if ($errors->any() && ! request()->routeIs('login', 'password.change'))
            <div class="mb-4 rounded-xl border border-red-200 bg-red-50 p-3 text-red-900" role="alert">
                <div class="mb-1 font-semibold">يرجى تصحيح التالي:</div>
                <ul class="list-disc pe-5">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif
        @yield('content')
    </main>

    <footer class="py-4 text-center text-xs text-slate-400">OHON · نظام إدارة المساعدات</footer>

    <script>
        (function () {
            var b = document.getElementById('menu-btn'), n = document.getElementById('nav');
            if (b && n) b.addEventListener('click', function () {
                var open = n.classList.toggle('hidden') === false;
                b.setAttribute('aria-expanded', open ? 'true' : 'false');
            });
            // Prevent double submits and show progress.
            document.addEventListener('submit', function (e) {
                var f = e.target;
                if (e.defaultPrevented || f.dataset.noLoading !== undefined) return;
                setTimeout(function () {
                    f.querySelectorAll('button:not([type=button])').forEach(function (btn) {
                        btn.disabled = true;
                        btn.dataset.label = btn.textContent;
                        if (!btn.name) btn.textContent = 'جارٍ التنفيذ…';
                    });
                }, 0);
            });
            // Back/forward cache: re-enable buttons.
            window.addEventListener('pageshow', function (e) {
                if (e.persisted) document.querySelectorAll('button[disabled]').forEach(function (b) { b.disabled = false; if (b.dataset.label) b.textContent = b.dataset.label; });
            });
        })();
    </script>
</body>
</html>
