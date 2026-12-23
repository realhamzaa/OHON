@extends('layouts.app')
@section('title', __('نقطة التوزيع'))
@section('content')
<x-page-heading :title="__('نقطة التوزيع')" :description="__('اختر الحملة والمركز للبدء')" />
<div class="pos-choices">
    @forelse ($options as $option)
        <a href="{{ route('pos.screen', [$option['campaign'], $option['center']]) }}" class="card pos-choice">
            <span class="section-mark" aria-hidden="true">▣</span>
            <div><strong><bdi>{{ $option['campaign']->name }}</bdi></strong><span><bdi>{{ $option['center']->name }}</bdi></span></div>
            <span class="crumb-divider" aria-hidden="true"></span>
        </a>
    @empty
        <x-empty>{{ __('لا توجد حملة نشطة أو لا تملك صلاحية التوزيع في أي مركز.') }}</x-empty>
    @endforelse
</div>
@endsection
