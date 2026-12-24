@extends('layouts.app')
@section('title', __('الحملات'))
@section('width', 'max-w-4xl')
@section('content')
<x-page-heading :title="__('الحملات')" />
<form method="GET" class="card filter-bar">
    <label>{{ __('الحالة') }}
        <select name="status" class="mt-1 block w-full"><option value="">{{ __('كل الحالات') }}</option>
            @foreach ($statusAr as $key => $label)<option value="{{ $key }}" @selected(request('status') === $key)>{{ __($label) }}</option>@endforeach
        </select>
    </label>
    <button class="btn btn-primary">{{ __('تطبيق') }}</button>
</form>
<div class="module-split">
    <section aria-label="{{ __('الحملات') }}" class="space-y-2">
        @forelse ($list as $campaign)
            <a href="{{ route('admin.campaigns.show', $campaign) }}" class="card module-link">
                <span class="section-mark" aria-hidden="true">⚑</span>
                <div><strong><bdi>{{ $campaign->name }}</bdi></strong><small><bdi>{{ $campaign->code }}</bdi></small></div>
                <x-badge :tone="$campaign->status === 'active' ? 'success' : 'neutral'">{{ \App\Support\Labels::get(\App\Support\Labels::CAMPAIGN, $campaign->status) }}</x-badge>
            </a>
        @empty <x-empty>{{ __('لا توجد حملات.') }}</x-empty> @endforelse
        {{ $list->links() }}
    </section>
    <x-action-drawer :label="__('إنشاء حملة')" :open="$errors->any()">
        <form method="POST" action="{{ route('admin.campaigns.store') }}" class="space-y-3">
            @csrf
            <x-field name="name" :label="__('اسم الحملة')" required />
            <x-field name="starts_on" type="date" :label="__('تاريخ البداية')" />
            <x-field name="ends_on" type="date" :label="__('تاريخ النهاية')" />
            <button class="btn btn-primary w-full">{{ __('إنشاء حملة') }}</button>
        </form>
    </x-action-drawer>
</div>
@endsection
