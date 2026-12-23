<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('en') ? 'ltr' : 'rtl' }}">
<head>
    <meta name="ohon-timezone" content="{{ \App\Support\OperationalDate::timezone() }}">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#164939">
    <title>@yield('title', 'OHON') - OHON</title>
    <script>
        try {
            const theme = localStorage.getItem('ohon-theme');
            if (theme === 'dark' || (theme === 'auto' && matchMedia('(prefers-color-scheme: dark)').matches)) document.documentElement.classList.add('dark');
            if (localStorage.getItem('ohon-sidebar') === 'compact') document.documentElement.dataset.sidebar = 'compact';
        } catch {}
    </script>
    @if (app()->isLocale('en'))
        <script type="application/json" id="ohon-locale-dictionary">@json(\App\Support\LocalizedText::browserDictionary())</script>
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body>
<a class="skip-link" href="#main-content">{{ __('انتقل إلى المحتوى') }}</a>
@if (($shell ?? null) && !($standalone ?? false))
    @php($glyphs = ['pos' => '▣', 'beneficiaries' => '◎', 'households' => '⌂', 'campaigns' => '⚑', 'lists' => '≡', 'approvals' => '✓', 'inventory' => '▤', 'movements' => '⇄', 'imports' => '↥', 'exports' => '↧', 'reports' => '▥', 'documents' => '▧', 'geo' => '◇', 'users' => '◉', 'portal' => '⊞', 'backups' => '◫', 'home' => '⊞', 'staff' => '◉', 'stock' => '▤', 'activity' => '↻', 'settings' => '⚙'])
    <div class="workspace">
        <button type="button" id="sidebar-overlay" class="sidebar-overlay" data-sidebar-close aria-hidden="true" tabindex="-1"></button>
        <aside id="sidebar" class="sidebar no-print" aria-label="{{ __('التنقل الرئيسي') }}">
            <div class="sidebar-brand">
                <x-brand :href="$shell['home']" />
                <button type="button" class="sidebar-dismiss icon-button" data-sidebar-close aria-label="{{ __('إغلاق القائمة') }}">×</button>
            </div>
            @if ($shell['orgName'])
                <div class="sidebar-context">
                    <span class="context-dot" aria-hidden="true"></span>
                    <bdi>{{ $shell['orgName'] }}</bdi>
                </div>
            @endif
            <nav class="sidebar-menu" aria-label="{{ __('التنقل الرئيسي') }}">
                @if ($shell['kind'] === 'admin')
                    <a href="{{ route('admin.dashboard') }}" class="sidebar-link" title="{{ __('الرئيسية') }}" @if(request()->routeIs('admin.dashboard')) aria-current="page" @endif>
                        <span aria-hidden="true" class="nav-icon">⊞</span><span class="nav-label">{{ __('الرئيسية') }}</span>
                    </a>
                @endif
                @foreach ($shell['groups'] as $group)
                    <section class="sidebar-group" aria-label="{{ __($group['title']) }}">
                        <h2>{{ __($group['title']) }}</h2>
                        @foreach ($group['links'] as $link)
                            @php($parts = explode('.', $link['route']))
                            @php($icon = $glyphs[$parts[2] ?? ''] ?? $glyphs[$parts[1] ?? ''] ?? $glyphs[$parts[0]] ?? '◇')
                            <a href="{{ route($link['route']) }}" class="sidebar-link" title="{{ __($link['label']) }}"
                               @if (request()->routeIs(...$link['match'])) aria-current="page" @endif>
                                <span aria-hidden="true" class="nav-icon">{{ $icon }}</span><span class="nav-label">{{ __($link['label']) }}</span>
                            </a>
                        @endforeach
                    </section>
                @endforeach
            </nav>
        </aside>
        <div class="workspace-body">
            <header class="toolbar no-print">
                <div class="toolbar-start">
                    <button type="button" id="sidebar-open" class="icon-button sidebar-toggle-mobile" aria-controls="sidebar" aria-expanded="false" aria-label="{{ __('فتح القائمة') }}"><span class="menu-icon" aria-hidden="true"></span></button>
                    <button type="button" class="icon-button sidebar-toggle-desktop" data-sidebar-toggle aria-controls="sidebar" aria-pressed="false" aria-label="{{ __('طي القائمة أو توسيعها') }}"><span class="menu-icon" aria-hidden="true"></span></button>
                    <div class="toolbar-context">
                        @if ($shell['kind'] === 'pos')
                            <a href="{{ route('pos.select') }}">{{ __('نقطة التوزيع') }}</a>
                        @else
                            <bdi>{{ $shell['orgName'] }}</bdi>
                        @endif
                        @if ($shell['centers']->count() > 1)
                            <form method="POST" action="{{ route('center.switch') }}" data-no-loading>@csrf
                                <select name="membership_id" onchange="this.form.submit()" aria-label="{{ __('المركز') }}">
                                    @foreach ($shell['centers'] as $cm)<option value="{{ $cm->id }}" @selected($shell['currentCenter']?->id === $cm->id)>{{ $cm->center->name }}</option>@endforeach
                                </select>
                            </form>
                        @elseif ($shell['currentCenter'])
                            <bdi class="toolbar-center">{{ $shell['currentCenter']->center->name }}</bdi>
                        @endif
                    </div>
                </div>
                <div class="toolbar-end">
                    @if ($shell['notificationsUrl'])
                        <a href="{{ $shell['notificationsUrl'] }}" class="icon-button notification-button" aria-label="{{ __('الإشعارات') }}{{ $shell['unread'] ? ' · '.$shell['unread'] : '' }}">
                            <span class="bell-icon" aria-hidden="true"></span>
                            @if ($shell['unread'] > 0)<span class="notification-count">{{ $shell['unread'] > 99 ? '99+' : $shell['unread'] }}</span>@endif
                        </a>
                    @endif
                    <x-language-picker />
                    <button type="button" class="icon-button theme-button" data-theme-toggle aria-pressed="false" aria-label="{{ __('تبديل المظهر') }}" title="{{ __('تبديل المظهر') }}">◐</button>
                    <x-dropdown profile>
                        <x-slot:trigger><span class="avatar" aria-hidden="true">{{ mb_substr(auth()->user()->name, 0, 1) }}</span><bdi class="profile-name">{{ auth()->user()->name }}</bdi><span class="sr-only">{{ __('الحساب') }}</span></x-slot:trigger>
                        <strong class="dropdown-name"><bdi>{{ auth()->user()->name }}</bdi></strong>
                        <a href="{{ route('password.change') }}">{{ __('تغيير كلمة المرور') }}</a>
                        <form method="POST" action="{{ route('logout') }}">@csrf<button>{{ __('تسجيل الخروج') }}</button></form>
                    </x-dropdown>
                </div>
            </header>
            <main id="main-content" class="workspace-main @yield('width', 'max-w-5xl')" tabindex="-1">
                @if (count($shell['crumbs']) > 1)<x-breadcrumbs :items="$shell['crumbs']" />@endif
                @include('partials.flash')
                @yield('content')
            </main>
        </div>
    </div>
@else
    <div class="guest-workspace">
        @unless ($standalone ?? false)
        <header class="guest-toolbar no-print">
            <x-brand :href="url('/')" />
            <div class="toolbar-end">
                <x-language-picker />
                <button type="button" class="icon-button theme-button" data-theme-toggle aria-pressed="false" aria-label="{{ __('تبديل المظهر') }}">◐</button>
            </div>
        </header>
        @endunless
        <main id="main-content" class="guest-main @yield('width', 'max-w-2xl')" tabindex="-1">
            @include('partials.flash')
            @yield('content')
        </main>
    </div>
@endif
<dialog id="confirm-dialog" class="dialog-panel" aria-labelledby="confirm-text">
    <form method="dialog" class="space-y-4 p-5" data-no-loading>
        <p id="confirm-text" class="font-semibold"></p>
        <div class="flex justify-end gap-2">
            <button value="cancel" class="btn btn-light" autofocus>{{ __('إلغاء') }}</button>
            <button value="ok" class="btn btn-danger">{{ __('تأكيد') }}</button>
        </div>
    </form>
</dialog>
<div id="toasts" class="pointer-events-none fixed bottom-4 end-4 z-[60] flex w-80 max-w-[calc(100%-2rem)] flex-col gap-2" aria-live="polite"></div>
</body>
</html>
