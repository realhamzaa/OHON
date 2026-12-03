@extends('layouts.app')
@section('title', 'طلب بوابة')
@section('content')
<div class="card space-y-2">
    <h1 class="text-xl font-bold">{{ $q->type === 'register' ? 'طلب تسجيل جديد' : 'طلب تحديث بيانات' }}</h1>
    <dl class="grid gap-2 text-sm sm:grid-cols-2">
        <div><dt class="text-slate-500">الاسم</dt><dd>{{ $q->full_name }}</dd></div>
        <div><dt class="text-slate-500">رقم الهوية</dt><dd dir="ltr">{{ $q->national_id }}</dd></div>
        <div><dt class="text-slate-500">الهاتف</dt><dd dir="ltr">{{ $q->phone }}</dd></div>
        <div><dt class="text-slate-500">الجنس / الميلاد</dt><dd>{{ ['male' => 'ذكر', 'female' => 'أنثى'][$q->gender] ?? '-' }} / {{ $q->date_of_birth ? substr((string) $q->date_of_birth, 0, 10) : '-' }}</dd></div>
        <div class="sm:col-span-2"><dt class="text-slate-500">العنوان</dt><dd>{{ $addressLabel ?: '-' }}</dd></div>
        <div class="sm:col-span-2"><dt class="text-slate-500">ملاحظات</dt><dd>{{ $q->note ?: '-' }}</dd></div>
        <div><dt class="text-slate-500">الرمز</dt><dd dir="ltr">{{ $q->tracking_code }}</dd></div>
        <div><dt class="text-slate-500">الحالة</dt><dd>{{ ['pending' => 'قيد المراجعة', 'approved' => 'مقبول', 'rejected' => 'مرفوض'][$q->status] }} {{ $q->review_note }}</dd></div>
    </dl>
    @if ($q->type === 'register' && $exists)<p class="rounded bg-amber-50 p-2 text-sm text-amber-900">يوجد مستفيد مسجّل بهذا الرقم. الموافقة ستفشل؛ ارفض الطلب.</p>@endif
    @if ($q->type === 'update' && ! $exists)<p class="rounded bg-amber-50 p-2 text-sm text-amber-900">لا يوجد مستفيد بهذا الرقم لتحديثه.</p>@endif
    @if ($q->status === 'pending')
    <div class="grid gap-3 border-t pt-3 sm:grid-cols-2">
        <form method="POST" action="{{ route('admin.portal.approve', $q->id) }}">@csrf<button class="btn btn-primary w-full">موافقة وتطبيق على السجل</button></form>
        <form method="POST" action="{{ route('admin.portal.reject', $q->id) }}" class="flex gap-2">@csrf<input name="reason" placeholder="سبب الرفض" class="flex-1" required><button class="btn btn-danger">رفض</button></form>
    </div>
    @endif
</div>
@endsection
