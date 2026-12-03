@extends('layouts.app')
@section('title', $b->full_name)
@section('width', 'max-w-3xl')
@section('content')
<div class="space-y-4">
<div class="rounded-lg bg-white p-6 shadow">
    <div class="flex items-start justify-between gap-2">
        <div><h1 class="text-2xl font-bold">{{ $b->full_name }}</h1>
            <div class="text-slate-600" dir="ltr">{{ $b->national_id }} · {{ $b->beneficiary_number }}</div></div>
        <a href="{{ route('admin.beneficiaries.edit', $b) }}" class="btn btn-dark btn-sm">تعديل</a>
    </div>
    <dl class="mt-4 grid grid-cols-2 gap-2 text-sm">
        <dt>الهاتف</dt><dd dir="ltr">{{ $b->phone ?: '-' }}</dd>
        <dt>الجنس</dt><dd>{{ ['male' => 'ذكر', 'female' => 'أنثى'][$b->gender] ?? '-' }}</dd>
        <dt>تاريخ الميلاد</dt><dd>{{ $b->date_of_birth?->format('Y-m-d') ?: '-' }}</dd>
        <dt>الحالة</dt><dd>{{ $b->is_active ? 'فعّال' : 'غير فعّال' }}</dd>
        <dt>الأسرة</dt>
        <dd>@if ($membership)<a class="text-emerald-800 underline" href="{{ route('admin.households.show', $membership->household) }}">{{ $membership->household->code }}</a>{{ $membership->is_head ? ' (رب الأسرة)' : '' }}@else بدون أسرة @endif</dd>
        <dt>العنوان الحالي</dt>
        <dd>@if ($address){{ implode(' › ', array_filter([$addrParts['city'], $addrParts['neighborhood'], $address['address_line']])) ?: $areaName }} <span class="text-slate-500">({{ $address['source'] === 'override' ? 'عنوان خاص' : 'عنوان الأسرة' }})</span>@else - @endif</dd>
    </dl>
</div>
<div class="rounded-lg bg-white p-6 shadow">
    <h2 class="mb-2 font-bold">سجل التغييرات (القيم السابقة)</h2>
    @forelse ($histories as $h)
        <div class="border-t py-2 text-sm"><div class="text-slate-500" dir="ltr">{{ $h->created_at }}</div>
            @foreach ($h->old_values as $k => $v)<div>{{ \App\Support\Labels::FIELDS[$k] ?? $k }} (القيمة السابقة): {{ \App\Support\Labels::value($k, $v) }}</div>@endforeach</div>
    @empty <p class="text-sm text-slate-500">لا توجد تغييرات.</p> @endforelse
</div>
</div>
@endsection
