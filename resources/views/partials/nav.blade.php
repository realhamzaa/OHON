@if (\App\Support\Home::isOrgWide(auth()->user()) || ! \App\Support\Home::centerMembership(auth()->user()))
    @include('partials.nav-admin')
@else
    @if (isset($centerChoices) && $centerChoices->count() > 1)
        <form method="POST" action="{{ route('center.switch') }}" class="px-2">@csrf
            <select name="membership_id" onchange="this.form.submit()" aria-label="{{ \App\Support\LocalizedText::display('المركز') }}" class="rounded bg-white/10 px-2 py-1 text-sm text-white">
                @foreach ($centerChoices as $cm)<option class="text-slate-900" value="{{ $cm->id }}" @selected($currentCenterMembership && $cm->id === $currentCenterMembership->id)>{{ $cm->center->name }}</option>@endforeach
            </select>
        </form>
    @endif
    @foreach ([['center.home', \App\Support\LocalizedText::display('مركزي')], ['center.beneficiaries', \App\Support\LocalizedText::display('المستفيدون')], ['center.staff', \App\Support\LocalizedText::display('الموظفون')], ['center.stock', \App\Support\LocalizedText::display('المخزون')], ['center.activity', \App\Support\LocalizedText::display('النشاط')], ['center.settings', \App\Support\LocalizedText::display('الإعدادات')], ['pos.select', \App\Support\LocalizedText::display('نقطة التوزيع')]] as [$route, $label])
        <a href="{{ route($route) }}" class="rounded-lg px-3 py-2 text-sm font-semibold hover:bg-white/10 {{ request()->routeIs($route) ? 'bg-white/15' : '' }}">{{ $label }}</a>
    @endforeach
@endif
