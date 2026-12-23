@extends('layouts.app')
@section('title', __('إرسال بلاغ'))
@section('width', 'max-w-3xl')
@section('content')
<x-back-link :href="route('incidents.index')" class="mb-2" />
<x-page-heading :title="__('إرسال بلاغ')" />
<form class="card space-y-4" action="{{ route('incidents.store') }}" method="POST" enctype="multipart/form-data">
    @csrf
    <x-field name="title" :label="__('العنوان')" required />
    <label>{{ __('الوصف') }}<textarea name="description" class="mt-1 w-full" rows="5" required maxlength="8000">{{ old('description') }}</textarea></label>
    <div class="grid gap-3 sm:grid-cols-2">
        <x-select name="category" :label="__('التصنيف')" :options="array_map(fn($label)=>__($label),\App\Support\Labels::INCIDENT_CATEGORIES)" required />
        <x-select name="priority" :label="__('الأولوية')" value="normal" :options="array_map(fn($label)=>__($label),\App\Support\Labels::INCIDENT_PRIORITY)" required />
        <x-select name="center_id" :label="__('المركز')" :options="$centers" :required="!$orgwide" placeholder="—" />
        <x-select name="campaign_id" :label="__('الحملة')" :options="$campaigns" placeholder="—" />
    </div>
    <x-field name="national_id" :label="__('رقم هوية المستفيد')" dir="ltr" maxlength="30" />
    @if (request()->filled('household') && $orgwide)<input type="hidden" name="household_id" value="{{ request('household') }}">@endif
    <label class="block">{{ __('مرفق البلاغ') }}<input class="mt-1 block w-full" name="attachment" type="file" accept=".pdf,.png,.jpg,.jpeg"></label>
    <button class="btn btn-primary">{{ __('إرسال البلاغ') }}</button>
</form>
@endsection
