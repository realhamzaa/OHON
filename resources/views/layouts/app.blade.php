<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'OHON')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-100 text-slate-900">
    <header class="bg-slate-900 text-white">
        <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-2 px-4 py-3">
            <a href="{{ url('/') }}" class="text-lg font-bold">OHON</a>
            @auth
                <nav class="flex flex-wrap items-center gap-3 text-sm">
                    <a href="{{ route('pos.select') }}" class="hover:underline">التوزيع</a>
                    <a href="{{ route('admin.beneficiaries.index') }}" class="hover:underline">المستفيدون</a>
                    <a href="{{ route('admin.households.index') }}" class="hover:underline">الأسر</a>
                    <a href="{{ route('admin.campaigns.index') }}" class="hover:underline">الحملات</a>
                    <a href="{{ route('admin.geo.index') }}" class="hover:underline">المراكز والمناطق</a>
                    <a href="{{ route('admin.users.index') }}" class="hover:underline">الموظفون</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="rounded bg-slate-700 px-3 py-1">خروج</button>
                    </form>
                </nav>
            @endauth
        </div>
    </header>
    <main class="mx-auto @yield('width', 'max-w-2xl') px-4 py-6">
        @if (session('ok'))
            <div class="mb-4 rounded bg-emerald-100 p-3 text-emerald-900" role="status">{{ session('ok') }}</div>
        @endif
        @if ($errors->any() && ! request()->routeIs('login', 'password.change'))
            <div class="mb-4 rounded bg-red-100 p-3 text-red-900" role="alert">
                <ul class="list-disc pr-5">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif
        @yield('content')
    </main>
</body>
</html>
