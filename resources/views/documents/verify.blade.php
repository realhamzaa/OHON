@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('التحقق من وثيقة'))
@section('content')
<h1 class="mb-3 text-xl font-bold">{{ \App\Support\LocalizedText::display('التحقق من وثيقة') }}</h1>
<div class="card">
    <p class="mb-2 text-sm text-slate-600">{{ \App\Support\LocalizedText::display('رقم الوثيقة') }}: <span dir="ltr" class="font-mono">{{ $number }}</span></p>
    @if (! $v)
        <p class="rounded-lg bg-red-50 p-3 font-semibold text-red-800">✘ {{ \App\Support\LocalizedText::display('لا توجد وثيقة بهذا الرقم.') }}</p>
    @else
        @php($ok = $v['hash_ok'] && $v['signature_ok'])
        <p class="mb-3 rounded-lg p-3 font-semibold {{ $ok && $v['status'] === 'issued' ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-900' }}">
            @if (! $ok) ✘ {{ \App\Support\LocalizedText::display('فشل فحص السلامة: النسخة المخزّنة لا تطابق التوقيع. لا تعتمد هذه الوثيقة.') }}
            @elseif ($v['status'] === 'issued') ✔ {{ \App\Support\LocalizedText::display('وثيقة صادرة وسليمة.') }}
            @elseif ($v['status'] === 'cancelled') ⚠ {{ \App\Support\LocalizedText::display('هذه الوثيقة ملغاة.') }}
            @else ⚠ {{ \App\Support\LocalizedText::display('هذه الوثيقة استُبدلت بوثيقة أحدث.') }}
            @endif
        </p>
        <dl class="grid gap-2 text-sm sm:grid-cols-2">
            <div><dt class="text-slate-500">{{ \App\Support\LocalizedText::display('النوع') }}</dt><dd>{{ $v['type_name'] }}</dd></div>
            <div><dt class="text-slate-500">{{ \App\Support\LocalizedText::display('العنوان') }}</dt><dd>{{ $v['title'] }}</dd></div>
            <div><dt class="text-slate-500">{{ \App\Support\LocalizedText::display('تاريخ الإصدار') }}</dt><dd dir="ltr">{{ $v['issued_at'] }}</dd></div>
            <div><dt class="text-slate-500">{{ \App\Support\LocalizedText::display('الحالة') }}</dt><dd>{{ ['issued' => \App\Support\LocalizedText::display('صادرة'), 'cancelled' => \App\Support\LocalizedText::display('ملغاة'), 'replaced' => \App\Support\LocalizedText::display('مستبدلة')][$v['status']] }}@if ($v['cancelled_at']) ({{ $v['cancelled_at'] }})@endif</dd></div>
            @if ($v['replaced_by'])<div><dt class="text-slate-500">{{ \App\Support\LocalizedText::display('حلّت محلها') }}</dt><dd dir="ltr"><a class="underline" href="{{ route('documents.verify', $v['replaced_by']) }}">{{ $v['replaced_by'] }}</a></dd></div>@endif
            @if ($v['replaces'])<div><dt class="text-slate-500">{{ \App\Support\LocalizedText::display('استبدلت') }}</dt><dd dir="ltr"><a class="underline" href="{{ route('documents.verify', $v['replaces']) }}">{{ $v['replaces'] }}</a></dd></div>@endif
            <div class="sm:col-span-2"><dt class="text-slate-500">{{ \App\Support\LocalizedText::display('بصمة') }} SHA-256 {{ \App\Support\LocalizedText::display('للنسخة الأصلية') }}</dt><dd dir="ltr" class="break-all font-mono text-xs">{{ $v['sha256'] }}</dd></div>
            <div><dt class="text-slate-500">{{ \App\Support\LocalizedText::display('فحص البصمة') }}</dt><dd>{{ $v['hash_ok'] ? \App\Support\LocalizedText::display('سليم') : \App\Support\LocalizedText::display('غير مطابق') }}</dd></div>
            <div><dt class="text-slate-500">{{ \App\Support\LocalizedText::display('فحص التوقيع') }}</dt><dd>{{ $v['signature_ok'] ? \App\Support\LocalizedText::display('صحيح') : \App\Support\LocalizedText::display('غير صحيح') }}</dd></div>
        </dl>
        @if ($v['upload_match'] !== null)
            <p class="mt-3 rounded-lg p-3 font-semibold {{ $v['upload_match'] ? 'bg-emerald-50 text-emerald-800' : 'bg-red-50 text-red-800' }}">{{ $v['upload_match'] ? \App\Support\LocalizedText::display('✔ الملف الذي رفعته مطابق تماماً للنسخة الأصلية.') : \App\Support\LocalizedText::display('✘ الملف الذي رفعته لا يطابق النسخة الأصلية.') }}</p>
        @endif
        <form method="POST" action="{{ route('documents.verify', $number) }}" enctype="multipart/form-data" class="mt-4 space-y-2">@csrf
            <label class="block text-sm font-medium">{{ \App\Support\LocalizedText::display('تحقق من ملف الوثيقة الأصلي') }} (.json) {{ \App\Support\LocalizedText::display('الذي استلمته') }}</label>
            <input type="file" name="file" class="w-full" required>
            <button class="btn btn-dark btn-sm">{{ \App\Support\LocalizedText::display('فحص الملف') }}</button>
        </form>
        <p class="mt-3 text-xs text-slate-500">{{ \App\Support\LocalizedText::display('رمز') }} QR {{ \App\Support\LocalizedText::display('يفتح هذه الصفحة فقط. الدليل الحقيقي هو فحص البصمة والتوقيع أعلاه.') }}</p>
    @endif
</div>
@endsection
