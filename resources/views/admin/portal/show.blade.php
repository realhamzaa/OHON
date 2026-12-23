@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('طلب بوابة'))
@section('content')
<x-back-link :href="route('admin.portal.index',array_filter(['form'=>$q->form_id,'status'=>$q->status]))" class="mb-3" />
<div class="card space-y-2">
    <h1 class="text-xl font-bold">{{ $q->type === 'register' ? \App\Support\LocalizedText::display('طلب تسجيل جديد') : \App\Support\LocalizedText::display('طلب تحديث بيانات') }}</h1>
    <dl class="grid gap-2 text-sm sm:grid-cols-2">
        <div><dt class="text-slate-500">{{ \App\Support\LocalizedText::display('الاسم') }}</dt><dd>{{ $q->full_name }}</dd></div>
        <div><dt class="text-slate-500">{{ \App\Support\LocalizedText::display('رقم الهوية') }}</dt><dd dir="ltr">{{ $q->national_id }}</dd></div>
        <div><dt class="text-slate-500">{{ \App\Support\LocalizedText::display('الهاتف') }}</dt><dd dir="ltr">{{ $q->phone }}</dd></div>
        <div><dt class="text-slate-500">{{ \App\Support\LocalizedText::display('الجنس / الميلاد') }}</dt><dd>{{ ['male' => \App\Support\LocalizedText::display('ذكر'), 'female' => \App\Support\LocalizedText::display('أنثى')][$q->gender] ?? '-' }} / {{ $q->date_of_birth ? substr((string) $q->date_of_birth, 0, 10) : '-' }}</dd></div>
        <div class="sm:col-span-2"><dt class="text-slate-500">{{ \App\Support\LocalizedText::display('العنوان') }}</dt><dd>{{ $addressLabel ?: '-' }}</dd></div>
        <div class="sm:col-span-2"><dt class="text-slate-500">{{ \App\Support\LocalizedText::display('ملاحظات') }}</dt><dd>{{ $q->note ?: '-' }}</dd></div>
        <div><dt class="text-slate-500">{{ \App\Support\LocalizedText::display('الرمز') }}</dt><dd dir="ltr">{{ $q->tracking_code }}</dd></div>
        <div><dt class="text-slate-500">{{ \App\Support\LocalizedText::display('الحالة') }}</dt><dd>{{ ['pending' => \App\Support\LocalizedText::display('قيد المراجعة'), 'approved' => \App\Support\LocalizedText::display('مقبول'), 'rejected' => \App\Support\LocalizedText::display('مرفوض')][$q->status] }} {{ $q->review_note }}</dd></div>
    </dl>
    @if ($proposal)
        <h2 class="mt-3 border-t pt-3 font-semibold">{{ __('مقارنة البيانات السابقة والمقترحة') }}</h2>
        @include('forms.registration-comparison')
        @if ($stale)<p class="text-red-700">{{ __('تغيّر السجل منذ تقديم الطلب. اطلب مراجعة جديدة.') }}</p>@endif
    @endif
    @if ($reviewer)<p class="text-sm">{{ __('راجع الطلب') }} · {{ $reviewer }} · <bdi>{{ $q->reviewed_at }}</bdi></p>@endif
    @if ($q->type === 'register' && $exists && !$proposal)<p class="rounded bg-amber-50 p-2 text-sm text-amber-900">{{ \App\Support\LocalizedText::display('يوجد مستفيد مسجّل بهذا الرقم. الموافقة ستفشل؛ ارفض الطلب.') }}</p>@endif
    @if ($q->type === 'update' && ! $exists)<p class="rounded bg-amber-50 p-2 text-sm text-amber-900">{{ \App\Support\LocalizedText::display('لا يوجد مستفيد بهذا الرقم لتحديثه.') }}</p>@endif
    @if ($q->status === 'pending')
    <div class="grid gap-3 border-t pt-3 sm:grid-cols-2">
        @if (!$stale && ($q->type !== 'register' || !$exists) && ($q->type !== 'update' || ($exists && $proposal)))
            <form method="POST" action="{{ route('admin.portal.approve', $q->id) }}" class="space-y-2">
                @csrf
                <x-field name="reason" id="approval-reason" :label="__('ملاحظة الموافقة (اختياري)')" maxlength="500" />
                <button class="btn btn-primary">{{ \App\Support\LocalizedText::display('موافقة وتطبيق على السجل') }}</button>
            </form>
        @endif
        @if ($exists && (($proposal && $q->type === 'register') || (!$proposal && $q->type === 'update')))
            <form method="POST" action="{{ route('admin.portal.approve',$q->id) }}" class="space-y-2">
                @csrf
                <label class="flex items-center gap-2"><input type="checkbox" name="manual_review" value="1" required>{{ __('تحققت من الهوية والبيانات الحالية خارج النموذج.') }}</label>
                <x-field name="reason" id="manual-review-reason" :label="__('طريقة التحقق اليدوي')" maxlength="500" required />
                <button class="btn btn-primary">{{ __('اعتماد تحديث بعد التحقق اليدوي') }}</button>
            </form>
        @endif
        <form method="POST" action="{{ route('admin.portal.reject', $q->id) }}" class="flex gap-2">@csrf<input name="reason" placeholder="{{ \App\Support\LocalizedText::display('سبب الرفض') }}" class="flex-1" required><button class="btn btn-danger">{{ \App\Support\LocalizedText::display('رفض') }}</button></form>
    </div>
    @endif
</div>
@endsection
