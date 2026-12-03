@extends('layouts.app')
@section('title', 'التحقق من وثيقة')
@section('content')
<h1 class="mb-3 text-xl font-bold">التحقق من وثيقة</h1>
<div class="card">
    <p class="mb-2 text-sm text-slate-600">رقم الوثيقة: <span dir="ltr" class="font-mono">{{ $number }}</span></p>
    @if (! $v)
        <p class="rounded-lg bg-red-50 p-3 font-semibold text-red-800">✘ لا توجد وثيقة بهذا الرقم.</p>
    @else
        @php($ok = $v['hash_ok'] && $v['signature_ok'])
        <p class="mb-3 rounded-lg p-3 font-semibold {{ $ok && $v['status'] === 'issued' ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-900' }}">
            @if (! $ok) ✘ فشل فحص السلامة: النسخة المخزّنة لا تطابق التوقيع. لا تعتمد هذه الوثيقة.
            @elseif ($v['status'] === 'issued') ✔ وثيقة صادرة وسليمة.
            @elseif ($v['status'] === 'cancelled') ⚠ هذه الوثيقة ملغاة.
            @else ⚠ هذه الوثيقة استُبدلت بوثيقة أحدث.
            @endif
        </p>
        <dl class="grid gap-2 text-sm sm:grid-cols-2">
            <div><dt class="text-slate-500">النوع</dt><dd>{{ $v['type_name'] }}</dd></div>
            <div><dt class="text-slate-500">العنوان</dt><dd>{{ $v['title'] }}</dd></div>
            <div><dt class="text-slate-500">تاريخ الإصدار</dt><dd dir="ltr">{{ $v['issued_at'] }}</dd></div>
            <div><dt class="text-slate-500">الحالة</dt><dd>{{ ['issued' => 'صادرة', 'cancelled' => 'ملغاة', 'replaced' => 'مستبدلة'][$v['status']] }}@if ($v['cancelled_at']) ({{ $v['cancelled_at'] }})@endif</dd></div>
            @if ($v['replaced_by'])<div><dt class="text-slate-500">حلّت محلها</dt><dd dir="ltr"><a class="underline" href="{{ route('documents.verify', $v['replaced_by']) }}">{{ $v['replaced_by'] }}</a></dd></div>@endif
            @if ($v['replaces'])<div><dt class="text-slate-500">استبدلت</dt><dd dir="ltr"><a class="underline" href="{{ route('documents.verify', $v['replaces']) }}">{{ $v['replaces'] }}</a></dd></div>@endif
            <div class="sm:col-span-2"><dt class="text-slate-500">بصمة SHA-256 للنسخة الأصلية</dt><dd dir="ltr" class="break-all font-mono text-xs">{{ $v['sha256'] }}</dd></div>
            <div><dt class="text-slate-500">فحص البصمة</dt><dd>{{ $v['hash_ok'] ? 'سليم' : 'غير مطابق' }}</dd></div>
            <div><dt class="text-slate-500">فحص التوقيع</dt><dd>{{ $v['signature_ok'] ? 'صحيح' : 'غير صحيح' }}</dd></div>
        </dl>
        @if ($v['upload_match'] !== null)
            <p class="mt-3 rounded-lg p-3 font-semibold {{ $v['upload_match'] ? 'bg-emerald-50 text-emerald-800' : 'bg-red-50 text-red-800' }}">{{ $v['upload_match'] ? '✔ الملف الذي رفعته مطابق تماماً للنسخة الأصلية.' : '✘ الملف الذي رفعته لا يطابق النسخة الأصلية.' }}</p>
        @endif
        <form method="POST" action="{{ route('documents.verify', $number) }}" enctype="multipart/form-data" class="mt-4 space-y-2">@csrf
            <label class="block text-sm font-medium">تحقق من ملف الوثيقة الأصلي (.json) الذي استلمته</label>
            <input type="file" name="file" class="w-full" required>
            <button class="btn btn-dark btn-sm">فحص الملف</button>
        </form>
        <p class="mt-3 text-xs text-slate-500">رمز QR يفتح هذه الصفحة فقط. الدليل الحقيقي هو فحص البصمة والتوقيع أعلاه.</p>
    @endif
</div>
@endsection
