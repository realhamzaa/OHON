@extends('layouts.app')
@section('title', __('لوحة التحكم'))
@section('width', 'max-w-6xl')
@section('content')
@php
    $shown = array_diff_key($widgets, array_flip($hidden));
    $people = $shown['beneficiaries']['data'] ?? [];
    $pending = $shown['approvals']['data']['قيد الانتظار'] ?? null;
    $activeLabel = \App\Support\Labels::get(\App\Support\Labels::CAMPAIGN, 'active');
@endphp
<x-page-heading :title="__('لوحة التحكم')" :description="__('أهلاً').' '.auth()->user()->name">
    <x-slot:actions>
        <details class="dashboard-custom" data-dropdown>
            <summary class="btn btn-light">{{ __('تخصيص اللوحة') }}</summary>
            <form method="POST" action="{{ route('admin.dashboard.widgets') }}" class="card space-y-2">
                @csrf
                @foreach ($widgets as $key => $widget)
                    <label class="flex items-center gap-2"><input type="checkbox" name="visible[]" value="{{ $key }}" @checked(!in_array($key, $hidden, true))> {{ \App\Support\LocalizedText::display($widget['title']) }}</label>
                @endforeach
                <button class="btn btn-primary btn-sm w-full">{{ __('حفظ') }}</button>
            </form>
        </details>
    </x-slot:actions>
</x-page-heading>
@if ($people || isset($shown['campaigns']) || $pending !== null)
<div class="metric-grid">
    @if ($people)
        <x-metric :label="__('المستفيدون')" :value="number_format($people['المستفيدون'])" tone="strong" mark="◎" />
        <x-metric :label="__('الأسر')" :value="number_format($people['الأسر'])" mark="⌂" />
    @endif
    @if (isset($shown['campaigns']))
        <x-metric :label="__('الحملات النشطة')" :value="number_format($shown['campaigns']['data'][$activeLabel] ?? 0)" mark="⚑" />
    @endif
    @if ($pending !== null)
        <x-metric :label="__('موافقات بانتظارك')" :value="number_format($pending)" tone="alert" mark="✓" />
    @endif
</div>
@endif
<div class="dashboard-layout">
    @if (isset($shown['progress']))
        <section class="card">
            <div class="panel-heading"><h2>{{ \App\Support\LocalizedText::display($shown['progress']['title']) }}</h2><a href="{{ route('admin.campaigns.index') }}">{{ __('الحملات') }}</a></div>
            <div class="space-y-3">
                @forelse ($shown['progress']['rows'] as [$name, $value])
                    @php([$count, $total] = array_map('intval', explode('/', $value)))
                    <div>
                        <div class="flex items-center justify-between gap-2"><bdi>{{ $name }}</bdi><bdi class="text-sm tabular-nums">{{ $value }}</bdi></div>
                        <progress class="dashboard-progress" max="{{ max(1, $total) }}" value="{{ $count }}" aria-label="{{ $name }}"></progress>
                    </div>
                @empty
                    <x-empty>{{ __('لا توجد بيانات بعد.') }}</x-empty>
                @endforelse
            </div>
        </section>
    @endif
    @if (isset($shown['recent']))
        <section class="card">
            <div class="panel-heading"><h2>{{ __('آخر عمليات التسليم') }}</h2><a href="{{ route('admin.reports.show', 'delivery') }}">{{ __('التقارير') }}</a></div>
            <ul class="panel-list">
                @forelse ($shown['recent']['rows'] as [$date, $recipient])
                    <li><bdi>{{ $recipient }}</bdi><time dir="ltr">{{ $date }}</time></li>
                @empty
                    <li><x-empty>{{ __('لا توجد بيانات بعد.') }}</x-empty></li>
                @endforelse
            </ul>
        </section>
    @endif
    @foreach (['inventory', 'activity', 'centers', 'beneficiaries', 'campaigns', 'notifications'] as $key)
        @continue(!isset($shown[$key]))
        @php($widget = $shown[$key])
        <section class="card">
            <div class="panel-heading"><h2>{{ \App\Support\LocalizedText::display($widget['title']) }}</h2></div>
            <div class="panel-list">
                @isset($widget['data'])
                    @forelse ($widget['data'] as $label => $value)
                        <div><span>{{ \App\Support\LocalizedText::display($label) }}</span><strong class="tabular-nums">{{ number_format($value) }}</strong></div>
                    @empty
                        <x-empty>{{ __('لا توجد بيانات بعد.') }}</x-empty>
                    @endforelse
                @else
                    @forelse ($widget['rows'] as [$label, $value])
                        <div><bdi>{{ $label }}</bdi><bdi>{{ $value }}</bdi></div>
                    @empty
                        <x-empty>{{ __('لا توجد بيانات بعد.') }}</x-empty>
                    @endforelse
                @endisset
            </div>
        </section>
    @endforeach
</div>
@endsection
