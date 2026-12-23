@extends('layouts.app')
@section('title', $d->number)
@section('width', 'max-w-4xl')
@section('content')
<div class="mb-3 flex flex-wrap items-center justify-between gap-2 print:hidden">
    <a href="{{ route('admin.documents.index') }}" class="text-sm underline">← {{ \App\Support\LocalizedText::display('كل الوثائق') }}</a>
    <div class="flex gap-2"><a class="btn btn-light btn-sm" href="{{ route('admin.documents.download', $d->id) }}">{{ \App\Support\LocalizedText::display('تنزيل النسخة الأصلية') }}</a><button onclick="window.print()" class="btn btn-dark btn-sm">{{ \App\Support\LocalizedText::display('طباعة') }} / PDF</button></div>
</div>
<div class="card relative">
    @if ($d->status !== 'issued')<div class="mb-3 rounded-lg bg-amber-50 p-2 font-bold text-amber-900">{{ $d->status === 'cancelled' ? \App\Support\LocalizedText::display('ملغاة: ') . $d->cancel_reason : \App\Support\LocalizedText::display('مستبدلة بوثيقة أحدث') }}</div>@endif
    <div class="flex items-start justify-between gap-4">
        <div>
            <div class="text-sm text-slate-500">{{ $typeName }}</div>
            <h1 class="text-xl font-bold">{{ $d->title }}</h1>
            <div class="mt-1 font-mono text-sm" dir="ltr">{{ $d->number }}</div>
            <div class="text-sm text-slate-600">{{ \App\Support\LocalizedText::display('تاريخ الإصدار') }}: <span dir="ltr">{{ substr((string) $d->issued_at, 0, 16) }}</span></div>
        </div>
        <div class="text-center">
            @if ($qr)<div class="w-32">{!! $qr !!}</div>@endif
            <div class="mt-1 max-w-40 break-all text-[10px] text-slate-500" dir="ltr">{{ $url }}</div>
        </div>
    </div>
    @foreach ($content['lines'] ?? [] as $l)<p class="mt-2 text-sm">{{ $l }}</p>@endforeach
    @if (! empty($content['columns']))
    <div class="mt-3 overflow-x-auto"><table class="w-full text-sm">
        <thead class="bg-slate-100"><tr>@foreach ($content['columns'] as $c)<th class="p-2 text-start">{{ $c }}</th>@endforeach</tr></thead>
        <tbody>@foreach ($content['rows'] ?? [] as $row)<tr class="border-t">@foreach ($row as $cell)<td class="p-2">{{ $cell }}</td>@endforeach</tr>@endforeach</tbody>
    </table></div>
    @endif
    <div class="mt-4 border-t pt-2 text-[11px] text-slate-500" dir="ltr">SHA-256: {{ $d->sha256 }}<br>Signature (HMAC-SHA256): {{ $d->signature }}</div>
    <div class="mt-1 text-xs {{ $check && $check['hash_ok'] && $check['signature_ok'] ? 'text-emerald-700' : 'text-red-700' }} print:hidden">{{ $check && $check['hash_ok'] && $check['signature_ok'] ? \App\Support\LocalizedText::display('✔ فحص السلامة ناجح الآن') : \App\Support\LocalizedText::display('✘ فحص السلامة فشل') }}</div>
</div>
@if ($d->status === 'issued')
<div class="mt-4 grid gap-4 md:grid-cols-2 print:hidden">
    <form method="POST" action="{{ route('admin.documents.cancel', $d->id) }}" class="card space-y-2">@csrf
        <h2 class="font-bold">{{ \App\Support\LocalizedText::display('إلغاء الوثيقة') }}</h2><input name="reason" placeholder="{{ \App\Support\LocalizedText::display('سبب الإلغاء (مطلوب') }})" class="w-full" required>
        <button class="btn btn-danger btn-sm" onclick="return confirm('{!! \App\Support\LocalizedText::javascript('إلغاء الوثيقة؟ لا يمكن التراجع، والرقم لن يُعاد استخدامه.') !!}')">{{ \App\Support\LocalizedText::display('إلغاء') }}</button></form>
    <form method="POST" action="{{ route('admin.documents.replace', $d->id) }}" class="card space-y-2">@csrf
        <h2 class="font-bold">{{ \App\Support\LocalizedText::display('إصدار وثيقة بديلة (رقم جديد') }})</h2>
        @if ($isEvent)<textarea name="body" rows="3" placeholder="{{ \App\Support\LocalizedText::display('النص الجديد') }}" class="w-full" required></textarea>@else<p class="text-sm text-slate-600">{{ \App\Support\LocalizedText::display('تُعاد صياغة الوثيقة من البيانات الحالية.') }}</p>@endif
        <button class="btn btn-primary btn-sm">{{ \App\Support\LocalizedText::display('استبدال') }}</button></form>
</div>
@endif
@endsection
