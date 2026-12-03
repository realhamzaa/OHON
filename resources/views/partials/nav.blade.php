@php
    $groups = [
        ['title' => 'التوزيع', 'match' => ['pos.*'], 'links' => [['pos.select', 'نقطة التوزيع']]],
        ['title' => 'المستفيدون', 'match' => ['admin.beneficiaries.*', 'admin.households.*'], 'links' => [['admin.beneficiaries.index', 'المستفيدون'], ['admin.households.index', 'الأسر']]],
        ['title' => 'الحملات', 'match' => ['admin.campaigns.*', 'admin.lists.*', 'admin.approvals.*'], 'links' => [['admin.campaigns.index', 'الحملات'], ['admin.lists.index', 'القوائم المحفوظة'], ['admin.approvals.index', 'الموافقات']]],
        ['title' => 'المخزون', 'match' => ['admin.inventory.*'], 'links' => [['admin.inventory.index', 'المخزون'], ['admin.inventory.movements', 'سجل الحركات']]],
        ['title' => 'البيانات', 'match' => ['admin.imports.*', 'admin.reports.*', 'admin.documents.*'], 'links' => [['admin.imports.index', 'الاستيراد والتصدير'], ['admin.reports.index', 'التقارير'], ['admin.documents.index', 'الوثائق الرسمية']]],
        ['title' => 'الإدارة', 'match' => ['admin.geo.*', 'admin.users.*', 'admin.portal.*', 'admin.backups.*'], 'links' => [['admin.geo.index', 'المراكز والمناطق'], ['admin.users.index', 'الموظفون'], ['admin.portal.index', 'طلبات البوابة'], ['admin.backups.index', 'النسخ الاحتياطي']]],
    ];
@endphp
<a href="{{ route('admin.dashboard') }}" class="rounded-lg px-3 py-2 text-sm font-semibold hover:bg-white/10 {{ request()->routeIs('admin.dashboard') ? 'bg-white/15' : '' }}">الرئيسية</a>
@foreach ($groups as $g)
    <div class="group relative">
        <button type="button" class="flex w-full items-center justify-between gap-1 rounded-lg px-3 py-2 text-sm font-semibold hover:bg-white/10 {{ request()->routeIs(...$g['match']) ? 'bg-white/15' : '' }}">
            {{ $g['title'] }} <span aria-hidden="true" class="text-xs opacity-70">▾</span>
        </button>
        <div class="z-30 min-w-48 space-y-0.5 pe-2 ps-3 md:absolute md:start-0 md:top-full md:hidden md:rounded-xl md:bg-white md:p-2 md:text-slate-900 md:shadow-xl md:ring-1 md:ring-slate-200 md:group-focus-within:block md:group-hover:block">
            @foreach ($g['links'] as [$route, $label])
                <a href="{{ route($route) }}" class="block rounded-lg px-3 py-2 text-sm hover:bg-emerald-50 md:hover:bg-emerald-50 {{ request()->routeIs($route) ? 'font-bold' : '' }}">{{ $label }}</a>
            @endforeach
        </div>
    </div>
@endforeach
