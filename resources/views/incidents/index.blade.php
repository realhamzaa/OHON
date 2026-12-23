@extends('layouts.app')
@section('title', __('البلاغات التشغيلية'))
@section('content')
<x-page-heading :title="__('البلاغات التشغيلية')">
    <x-slot:actions><a href="{{ route('incidents.create') }}" class="btn btn-primary">{{ __('إرسال بلاغ') }}</a></x-slot:actions>
</x-page-heading>
<form method="GET" class="card filter-bar">
    <label>{{ __('الحالة') }}<select class="mt-1 block w-full" name="status">
        <option value="">{{ __('كل الحالات') }}</option>
        @foreach (\App\Support\Labels::INCIDENT_STATES as $state=>$label)<option value="{{ $state }}" @selected(request('status')===$state)>{{ __($label) }}</option>@endforeach
    </select></label>
    <button class="btn btn-primary">{{ __('عرض') }}</button>
</form>
<div class="space-y-2">
    @forelse ($rows as $row)
        <article class="card record-card">
            <div><a class="font-semibold underline" href="{{ route('incidents.show',$row->id) }}"><bdi>{{ $row->title }}</bdi></a>
                <p class="record-meta">{{ __(\App\Support\Labels::INCIDENT_CATEGORIES[$row->category]) }} · <bdi>{{ substr($row->created_at,0,16) }}</bdi></p>
            </div>
            <div class="flex flex-wrap gap-2">
                <x-badge :tone="$row->priority==='urgent'?'red':'slate'">{{ __(\App\Support\Labels::INCIDENT_PRIORITY[$row->priority]) }}</x-badge>
                <x-badge>{{ __(\App\Support\Labels::INCIDENT_STATES[$row->status]) }}</x-badge>
            </div>
        </article>
    @empty <x-empty>{{ __('لا توجد بلاغات.') }}</x-empty>
    @endforelse
    {{ $rows->links() }}
</div>
@endsection
