@if (\App\Support\Home::isOrgWide(auth()->user()) || ! \App\Support\Home::centerMembership(auth()->user()))
    @include('partials.nav-admin')
@else
    @foreach ([['center.home', 'مركزي'], ['center.beneficiaries', 'المستفيدون'], ['center.staff', 'الموظفون'], ['center.stock', 'المخزون'], ['pos.select', 'نقطة التوزيع']] as [$route, $label])
        <a href="{{ route($route) }}" class="rounded-lg px-3 py-2 text-sm font-semibold hover:bg-white/10 {{ request()->routeIs($route) ? 'bg-white/15' : '' }}">{{ $label }}</a>
    @endforeach
@endif
