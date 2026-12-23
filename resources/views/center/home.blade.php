@extends('layouts.app')
@section('title', __('مركزي'))
@section('width', 'max-w-6xl')
@section('content')
<x-page-heading :title="$center->name">
    <x-slot:actions>
        <a class="btn btn-primary" href="{{ route('center.beneficiaries') }}">{{ __('مستفيدو المركز') }}</a>
        <form method="POST" action="{{ route('center.exports.create', 'receipts') }}">@csrf<button class="btn btn-light">{{ __('تجهيز الملف') }} CSV</button></form>
    </x-slot:actions>
</x-page-heading>
<div class="metric-grid">
    <x-metric :label="__('الموظفون')" :value="number_format($staffCount)" tone="strong" mark="◎" />
    <x-metric :label="__('الحملات')" :value="number_format(count($campaigns))" mark="⚑" />
    <x-metric :label="__('عدد الاستحقاقات')" :value="number_format(array_sum(array_column($campaigns, 'total')))" mark="✓" />
</div>
<div class="dashboard-layout">
    <section class="card">
        <div class="panel-heading"><h2>{{ __('الحملات في هذا المركز') }}</h2></div>
        @forelse ($campaigns as $campaign)
            <div class="border-t border-slate-200 py-3">
                <div class="flex items-center justify-between gap-2"><strong><bdi>{{ $campaign['name'] }}</bdi></strong><x-badge>{{ $campaign['status'] }}</x-badge></div>
                <p class="mt-1 text-sm text-slate-600">{{ __('عدد الاستحقاقات') }} <b>{{ $campaign['total'] }}</b></p>
                <ul class="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-sm">
                    @foreach ($campaign['by'] as $label => $count)<li>{{ $label }} <strong>{{ $count }}</strong></li>@endforeach
                </ul>
            </div>
        @empty
            <x-empty>{{ __('لا توجد استحقاقات موزّعة على هذا المركز بعد.') }}</x-empty>
        @endforelse
    </section>
    <section class="card">
        <div class="panel-heading"><h2>{{ __('آخر عمليات التسليم') }}</h2><a href="{{ route('center.activity') }}">{{ __('سجل النشاط') }}</a></div>
        <ul class="panel-list">
            @forelse ($receipts as $receipt)
                <li><div><strong><bdi>{{ $receipt->recipient_name }}</bdi></strong>
                    @if ($receipt->is_proxy)<small>{{ __('بالوكالة') }}</small>@endif
                    @if ($receipt->cancelled_at)<small>{{ __('تسليم ملغى') }}</small>@endif
                    <div class="text-xs text-slate-500"><bdi>{{ $receipt->clerk }}</bdi></div></div>
                    <time dir="ltr">{{ substr((string) $receipt->created_at, 0, 16) }}</time>
                </li>
            @empty
                <li>{{ __('لا توجد بيانات بعد.') }}</li>
            @endforelse
        </ul>
    </section>
</div>
@endsection
