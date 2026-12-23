@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('المستفيدون'))
@section('width', 'max-w-5xl')
@section('content')
<x-page-heading :title="__('المستفيدون')">
    <x-slot:actions><a href="{{ route('admin.beneficiaries.create') }}" class="btn btn-primary">{{ __('إضافة مستفيد') }}</a></x-slot:actions>
</x-page-heading>
<form method="GET" data-registry-search class="card mb-4 grid items-end gap-3 sm:grid-cols-[1fr_12rem_12rem_auto]">
    <label>{{ \App\Support\LocalizedText::display('البحث') }} <input name="q" class="mt-1 w-full" value="{{ $q }}" placeholder="{{ \App\Support\LocalizedText::display('الاسم أو الرقم أو الهاتف') }}" maxlength="200"></label>
    <label>{{ \App\Support\LocalizedText::display('البحث حسب') }}
        <select name="field" class="mt-1 w-full">
            @foreach (['any' => \App\Support\LocalizedText::display('الحقول الأساسية'), 'name' => \App\Support\LocalizedText::display('بداية الاسم الكامل'), 'identity' => \App\Support\LocalizedText::display('رقم الهوية'), 'number' => \App\Support\LocalizedText::display('الرقم الداخلي'), 'phone' => \App\Support\LocalizedText::display('الهاتف'), 'household' => \App\Support\LocalizedText::display('مرجع الأسرة'), 'qr' => \App\Support\LocalizedText::display('الهوية من قارئ QR')] as $value => $label)
                <option value="{{ $value }}" @selected($field === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </label>
    <label>{{ \App\Support\LocalizedText::display('المنطقة') }}
        <select name="area" class="mt-1 w-full">
            <option value="">{{ \App\Support\LocalizedText::display('كل المناطق') }}</option>
            @foreach ($areas as $area)<option value="{{ $area->id }}" @selected(request('area') === $area->id)>{{ $area->displayName() }}</option>@endforeach
        </select>
    </label>
    <button class="btn btn-primary">{{ \App\Support\LocalizedText::display('بحث') }}</button>
    <div class="sm:col-span-4">
        <button type="button" class="btn btn-light btn-sm" data-scan-registry>{{ \App\Support\LocalizedText::display('مسح') }} QR {{ \App\Support\LocalizedText::display('بالكاميرا') }}</button>
        <p data-scan-status role="status" class="mt-2 text-sm"></p>
        <dialog data-scan-dialog aria-labelledby="registry-qr-title" class="rounded-lg p-4">
            <h2 id="registry-qr-title" class="mb-2 font-semibold">{{ \App\Support\LocalizedText::display('مسح رمز المستفيد') }}</h2>
            <video playsinline muted class="aspect-video w-full max-w-sm rounded bg-slate-900"></video>
            <button type="button" class="btn btn-light mt-2" data-close-modal>{{ \App\Support\LocalizedText::display('إغلاق') }}</button>
        </dialog>
    </div>
</form>
<div class="data-panel">
<table class="w-full text-start text-sm table-stack">
    <thead class="bg-slate-50"><tr><th class="p-2">{{ \App\Support\LocalizedText::display('الرقم') }}</th><th class="p-2">{{ \App\Support\LocalizedText::display('الاسم') }}</th><th class="p-2">{{ \App\Support\LocalizedText::display('رقم الهوية') }}</th><th class="p-2">{{ \App\Support\LocalizedText::display('الهاتف') }}</th><th class="p-2">{{ \App\Support\LocalizedText::display('الحالة') }}</th></tr></thead>
    <tbody>
    @forelse ($list as $b)
        <tr class="border-t"><td data-label="{{ __('الرقم') }}" class="p-2">{{ $b->beneficiary_number }}</td>
            <td data-label="{{ __('الاسم') }}" class="p-2"><a class="text-emerald-800 underline" href="{{ route('admin.beneficiaries.show', $b) }}"><bdi>{{ $b->displayName() }}</bdi></a>
                @if ($b->full_name_ar && $b->full_name_en && $b->full_name_ar !== $b->full_name_en)
                    <div class="text-slate-600"><bdi>{{ app()->isLocale('en') ? $b->full_name_ar : $b->full_name_en }}</bdi></div>
                @endif
            </td>
            <td data-label="{{ __('رقم الهوية') }}" class="p-2" dir="ltr">{{ $b->national_id }}</td><td data-label="{{ __('الهاتف') }}" class="p-2" dir="ltr">{{ $b->phone }}</td>
            <td data-label="{{ __('الحالة') }}" class="p-2">{{ $b->is_active ? \App\Support\LocalizedText::display('فعّال') : \App\Support\LocalizedText::display('غير فعّال') }}</td></tr>
    @empty
        <tr><td colspan="5" class="p-4 text-center text-slate-500">{{ \App\Support\LocalizedText::display('لا يوجد مستفيدون.') }}</td></tr>
    @endforelse
    </tbody>
</table>
</div>
<div class="mt-4">{{ $list->links() }}</div>
@endsection
