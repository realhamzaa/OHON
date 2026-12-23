@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('قوائم التوزيع'))
@section('width', 'max-w-5xl')
@section('content')
<x-page-heading :title="__('قوائم التوزيع')" :description="$c->name">
    <x-slot:actions><a href="{{ route('admin.campaigns.show', $c) }}" class="btn btn-light">{{ __('رجوع للحملة') }}</a></x-slot:actions>
</x-page-heading>
<form method="GET" class="card filter-bar">
    <label class="min-w-0 flex-1">{{ __('الاسم أو الهوية أو مرجع الأسرة') }}<input name="q" value="{{ $term }}" class="mt-1 w-full"></label>
    <label>{{ __('المركز') }}<select name="center" class="mt-1 block w-full"><option value="">{{ __('كل المراكز') }}</option>
        @foreach ($centers as $ce)<option value="{{ $ce->id }}" @selected($centerId === $ce->id)>{{ $ce->name }}</option>@endforeach</select></label>
    <x-field name="date" type="date" :label="__('يوم التوزيع')" :value="$date" />
    <label class="flex items-center gap-2"><input name="schedule" type="checkbox" value="unscheduled" @checked($schedule)>{{ __('بلا موعد') }}</label>
    <button class="btn btn-primary">{{ __('عرض') }}</button>
</form>
<div class="space-y-2">
@forelse ($list as $row)
    <div class="card !p-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div><b><bdi>{{ $row['label'] }}</bdi></b> <x-badge>{{ __($statusAr[$row['e']->status] ?? $row['e']->status) }}</x-badge></div>
            <div class="text-sm">{{ \App\Support\LocalizedText::display('المركز') }}: {{ $centers->firstWhere('id', $row['a']->center_id)->name ?? '?' }} {{ $row['a']->source === 'manual' ? \App\Support\LocalizedText::display('(يدوي)') : '' }}</div>
        </div>
        <p class="mt-1 text-sm">{{ __('يوم التوزيع') }} · <bdi>{{ $row['a']->scheduled_on?->toDateString() ?? __('بلا موعد') }}</bdi></p>
        @if (in_array($c->status, ['preparing', 'approved', 'active']))
        <form method="POST" action="{{ route('admin.campaigns.reassign', [$c, $row['a']]) }}" class="mt-2 flex flex-wrap gap-2 text-sm">
            @csrf
            <select name="center_id" aria-label="{{ __('المركز') }}">
                @foreach ($centers->where('is_active',true) as $ce)
                    <option value="{{ $ce->id }}" @selected($ce->id === $row['a']->center_id)>{{ $ce->name }}</option>
                @endforeach
            </select>
            @if (!empty($c->distribution_schedule['days']))
                <select name="scheduled_on" aria-label="{{ __('يوم التوزيع') }}">
                    <option value="">{{ __('حفظ الموعد أو اختيار أول يوم متاح') }}</option>
                    @foreach (collect($c->distribution_schedule['days'])->keys()->sort() as $day)
                        @if ($day >= \App\Support\OperationalDate::today())
                            <option value="{{ $day }}">{{ $day }}</option>
                        @endif
                    @endforeach
                </select>
            @endif
            <input name="reason" placeholder="{{ \App\Support\LocalizedText::display('سبب النقل') }}" class="rounded border border-slate-300 p-1">
            <button class="btn btn-light btn-sm">{{ \App\Support\LocalizedText::display('تحديث المركز والموعد') }}</button>
        </form>
        @endif
        @if (in_array($row['e']->status, ['open', 'partial']))
        <form method="POST" action="{{ route('admin.campaigns.close', [$c, $row['e']]) }}" class="mt-1 flex flex-wrap gap-2 text-sm" data-confirm="{{ __('إغلاق الاستحقاق دون تسليم كامل؟') }}">
            @csrf
            <input name="reason" placeholder="{{ \App\Support\LocalizedText::display('سبب إغلاق الاستحقاق') }}" class="rounded border border-slate-300 p-1">
            <button class="rounded bg-red-100 px-2 py-1 text-red-800">{{ \App\Support\LocalizedText::display('إغلاق الاستحقاق') }}</button>
        </form>
        @endif
    </div>
@empty <p class="rounded bg-white p-4 shadow">{{ \App\Support\LocalizedText::display('لا توجد توزيعات.') }}</p> @endforelse
</div>
<div class="mt-4">{{ $list->links() }}</div>
@endsection
