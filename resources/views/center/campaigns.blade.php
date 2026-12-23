@extends('layouts.app')
@section('title', __('حملات المركز'))
@section('content')
<x-page-heading :title="__('حملات المركز')" />
<form class="card mb-4 grid gap-3 sm:grid-cols-3" method="POST" action="{{ route('center.campaigns.store') }}">
    @csrf
    <x-field name="name" :label="__('اسم الحملة')" required />
    <x-field name="starts_on" type="date" :label="__('تاريخ البداية')" />
    <x-field name="ends_on" type="date" :label="__('تاريخ النهاية')" />
    <button class="btn btn-primary">{{ __('إنشاء حملة') }}</button>
</form>
@forelse ($campaigns as $campaign)
    <article class="card mb-3">
        <strong>{{ $campaign->name }}</strong> · <bdi>{{ $campaign->code }}</bdi> · {{ \App\Support\Labels::get(\App\Support\Labels::CAMPAIGN,$campaign->status) }}
        @if (in_array($campaign->status,['draft','preparing'],true))
            <x-action-drawer :label="__('تواريخ الحملة')">
                <form method="POST" action="{{ route('center.campaigns.update',$campaign) }}" class="space-y-3">
                    @csrf @method('PATCH')
                    <x-field name="starts_on" :id="'start-'.$campaign->id" type="date" :label="__('تاريخ البداية')" :value="$campaign->starts_on?->toDateString()" />
                    <x-field name="ends_on" :id="'end-'.$campaign->id" type="date" :label="__('تاريخ النهاية')" :value="$campaign->ends_on?->toDateString()" />
                    <button class="btn btn-primary">{{ __('حفظ') }}</button>
                </form>
            </x-action-drawer>
        @endif
    </article>
@empty
    <x-empty>{{ __('لا توجد حملات مطابقة.') }}</x-empty>
@endforelse
{{ $campaigns->links() }}
@endsection
