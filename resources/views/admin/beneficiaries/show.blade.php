@extends('layouts.app')
@section('title', $b->displayName())
@section('width', 'max-w-3xl')
@section('content')
<x-back-link :href="route('admin.beneficiaries.index')" class="mb-2" />
<div class="space-y-4">
<div class="card">
    <div class="flex items-start justify-between gap-2">
        <div><h1 class="text-2xl font-bold"><bdi>{{ $b->displayName() }}</bdi></h1>
            <div class="text-slate-600" dir="ltr">{{ $b->national_id }} · {{ $b->beneficiary_number }}</div></div>
        <a href="{{ route('admin.beneficiaries.edit', $b) }}" class="btn btn-dark btn-sm">{{ \App\Support\LocalizedText::display('تعديل') }}</a>
    </div>
    <dl class="mt-4 grid grid-cols-2 gap-2 text-sm">
        <dt>{{ \App\Support\LocalizedText::display('الاسم بالعربية') }}</dt><dd><bdi>{{ $b->full_name_ar ?? '–' }}</bdi></dd>
        <dt>{{ \App\Support\LocalizedText::display('الاسم بالإنجليزية') }}</dt><dd><bdi>{{ $b->full_name_en ?? '–' }}</bdi></dd>
        @if ($b->full_name !== $b->full_name_ar && $b->full_name !== $b->full_name_en)
            <dt>{{ \App\Support\LocalizedText::display('الاسم المحفوظ سابقًا') }}</dt><dd><bdi>{{ $b->full_name }}</bdi></dd>
        @endif
        <dt>{{ \App\Support\LocalizedText::display('الهاتف') }}</dt><dd dir="ltr">{{ $b->phone ?: '-' }}</dd>
        <dt>{{ \App\Support\LocalizedText::display('الجنس') }}</dt><dd>{{ ['male' => \App\Support\LocalizedText::display('ذكر'), 'female' => \App\Support\LocalizedText::display('أنثى')][$b->gender] ?? '-' }}</dd>
        <dt>{{ \App\Support\LocalizedText::display('تاريخ الميلاد') }}</dt><dd>{{ $b->date_of_birth?->format('Y-m-d') ?: '-' }}</dd>
        <dt>{{ \App\Support\LocalizedText::display('الحالة') }}</dt><dd>{{ $b->is_active ? \App\Support\LocalizedText::display('فعّال') : \App\Support\LocalizedText::display('غير فعّال') }}</dd>
        <dt>{{ \App\Support\LocalizedText::display('الأسرة') }}</dt>
        <dd>@if ($membership)<a class="text-emerald-800 underline" href="{{ route('admin.households.show', $membership->household) }}">{{ $membership->household->code }}</a>{{ $membership->is_head ? \App\Support\LocalizedText::display(' (رب الأسرة)') : '' }}@else {{ \App\Support\LocalizedText::display('بدون أسرة') }} @endif</dd>
        <dt>{{ \App\Support\LocalizedText::display('العنوان الحالي') }}</dt>
        <dd>@if ($address){{ $addressLabel }} <span class="text-slate-500">({{ $address['source'] === 'override' ? \App\Support\LocalizedText::display('عنوان خاص') : \App\Support\LocalizedText::display('عنوان الأسرة') }})</span>@else - @endif</dd>
    </dl>
</div>
@include('admin.beneficiaries.family')
<div class="card">
    <h2 class="mb-2 font-bold">{{ \App\Support\LocalizedText::display('سجل التغييرات (القيم السابقة') }})</h2>
    @forelse ($histories as $h)
        <div class="border-t py-2 text-sm"><div class="text-slate-500" dir="ltr">{{ $h->created_at }}</div>
            @foreach ($h->old_values as $k => $v)<div>{{ \App\Support\Labels::get(\App\Support\Labels::FIELDS, $k) }} ({{ \App\Support\LocalizedText::display('القيمة السابقة') }}): {{ \App\Support\Labels::value($k, $v) }}</div>@endforeach</div>
    @empty <p class="text-sm text-slate-500">{{ \App\Support\LocalizedText::display('لا توجد تغييرات.') }}</p> @endforelse
</div>
</div>
@endsection
