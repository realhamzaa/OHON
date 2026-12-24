@php
    $groups = [
        ['title' => \App\Support\LocalizedText::display('التوزيع'), 'match' => ['pos.*'], 'links' => [['pos.select', \App\Support\LocalizedText::display('نقطة التوزيع')]]],
        ['title' => \App\Support\LocalizedText::display('المستفيدون'), 'match' => ['admin.beneficiaries.*', 'admin.households.*'], 'links' => [['admin.beneficiaries.index', \App\Support\LocalizedText::display('المستفيدون')], ['admin.households.index', \App\Support\LocalizedText::display('الأسر')]]],
        ['title' => \App\Support\LocalizedText::display('الحملات'), 'match' => ['admin.campaigns.*', 'admin.lists.*', 'admin.approvals.*'], 'links' => [['admin.campaigns.index', \App\Support\LocalizedText::display('الحملات')], ['admin.lists.index', \App\Support\LocalizedText::display('القوائم المحفوظة')], ['admin.approvals.index', \App\Support\LocalizedText::display('الموافقات')]]],
        ['title' => \App\Support\LocalizedText::display('المخزون'), 'match' => ['admin.inventory.*'], 'links' => [['admin.inventory.index', \App\Support\LocalizedText::display('المخزون')], ['admin.inventory.movements', \App\Support\LocalizedText::display('سجل الحركات')]]],
        ['title' => \App\Support\LocalizedText::display('البيانات'), 'match' => ['admin.imports.*', 'admin.intake.*', 'admin.reports.*', 'admin.documents.*'], 'links' => [['admin.imports.index', \App\Support\LocalizedText::display('الاستيراد والتصدير')], ['admin.intake.edit', __('متطلبات البيانات')], ['admin.reports.index', \App\Support\LocalizedText::display('التقارير')], ['admin.documents.index', \App\Support\LocalizedText::display('الوثائق الرسمية')]]],
        ['title' => \App\Support\LocalizedText::display('الإدارة'), 'match' => ['admin.geo.*', 'admin.users.*', 'admin.portal.*', 'admin.backups.*'], 'links' => [['admin.geo.index', \App\Support\LocalizedText::display('المراكز والمناطق')], ['admin.users.index', \App\Support\LocalizedText::display('الموظفون')], ['admin.portal.index', \App\Support\LocalizedText::display('طلبات البوابة')], ['admin.backups.index', \App\Support\LocalizedText::display('النسخ الاحتياطي')]]],
    ];
@endphp
<a href="{{ route('admin.dashboard') }}" class="rounded-lg px-3 py-2 text-sm font-semibold hover:bg-white/10 {{ request()->routeIs('admin.dashboard') ? 'bg-white/15' : '' }}">{{ \App\Support\LocalizedText::display('الرئيسية') }}</a>
@foreach ($groups as $g)
    <div class="group relative">
        <button type="button" class="flex w-full items-center justify-between gap-1 rounded-lg px-3 py-2 text-sm font-semibold hover:bg-white/10 {{ request()->routeIs(...$g['match']) ? 'bg-white/15' : '' }}">
            {{ $g['title'] }} <span aria-hidden="true" class="text-xs opacity-70">▾</span>
        </button>
        <div class="z-30 min-w-48 space-y-0.5 pe-2 ps-3 md:absolute md:start-0 md:top-full md:hidden md:rounded-xl md:bg-white md:p-2 md:text-slate-900 md:shadow-xl md:ring-1 md:ring-slate-200 md:group-focus-within:block md:group-hover:block">
            @foreach ($g['links'] as [$route, $label])
                @continue($route === 'admin.intake.edit' && !app(\App\Modules\Access\Services\AccessService::class)->can(auth()->user(), app(\App\Modules\Core\Services\CanonicalOrganization::class)->get()?->id ?? '', 'users.manage'))
                <a href="{{ route($route) }}" class="block rounded-lg px-3 py-2 text-sm hover:bg-emerald-50 md:hover:bg-emerald-50 {{ request()->routeIs($route) ? 'font-bold' : '' }}">{{ $label }}</a>
            @endforeach
        </div>
    </div>
@endforeach
@if (\App\Support\Home::orgWideMemberships(auth()->user())->unique('organization_id')->count() > 1)
@endif
