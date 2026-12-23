@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('النسخ الاحتياطي'))
@section('width', 'max-w-5xl')
@section('content')
<x-page-heading :title="\App\Support\LocalizedText::display('النسخ الاحتياطي')" />
<p class="mb-3 text-sm text-slate-600">{{ \App\Support\LocalizedText::display('النسخ مشفّرة') }} (AES-256) {{ \App\Support\LocalizedText::display('وتحتوي بيانات كل المنظمات. تُحفظ آخر 7 نسخ يومية و4 أسبوعية و3 شهرية تلقائياً. النسخ اليدوية وقبل الاستعادة لا تُحذف تلقائياً. قاعدة البيانات الحالية') }}: {{ $driver }}.</p>
<div class="mb-4 flex flex-wrap gap-3">
    <form method="POST" action="{{ route('admin.backups.run') }}">@csrf<button class="btn btn-primary">{{ \App\Support\LocalizedText::display('إنشاء نسخة احتياطية الآن') }}</button></form>
    <form method="POST" action="{{ route('admin.backups.upload') }}" enctype="multipart/form-data" class="flex items-center gap-2">@csrf
        <input type="file" name="file" required><button class="btn btn-light btn-sm">{{ \App\Support\LocalizedText::display('رفع نسخة من وسيط خارجي') }}</button></form>
</div>
<div class="data-panel">
<table class="w-full text-sm"><thead class="bg-slate-100"><tr><th class="p-2 text-start">{{ \App\Support\LocalizedText::display('التاريخ') }}</th><th class="p-2 text-start">{{ \App\Support\LocalizedText::display('النوع') }}</th><th class="p-2 text-start">{{ \App\Support\LocalizedText::display('الحالة') }}</th><th class="p-2 text-start">{{ \App\Support\LocalizedText::display('الحجم') }}</th><th class="p-2 text-start">{{ \App\Support\LocalizedText::display('آخر فحص') }}</th><th class="p-2"></th></tr></thead><tbody>
@forelse ($rows as $b)
<tr class="border-t align-top">
    <td class="p-2" dir="ltr">{{ substr((string) $b->started_at, 0, 16) }}</td>
    <td class="p-2">{{ ['daily' => \App\Support\LocalizedText::display('يومية'), 'manual' => \App\Support\LocalizedText::display('يدوية'), 'pre_restore' => \App\Support\LocalizedText::display('قبل استعادة'), 'imported' => \App\Support\LocalizedText::display('مرفوعة')][$b->kind] ?? $b->kind }}</td>
    <td class="p-2">@if ($b->status === 'ok')<span class="text-emerald-700">{{ \App\Support\LocalizedText::display('ناجحة') }}</span>@elseif ($b->status === 'failed')<span class="text-red-700">{{ \App\Support\LocalizedText::display('فشلت') }}</span><div class="max-w-xs break-words text-xs text-red-700">{{ $b->error }}</div>@else {{ \App\Support\LocalizedText::display('جارية') }} @endif</td>
    <td class="p-2" dir="ltr">{{ $b->size_bytes ? number_format($b->size_bytes / 1024, 1) . ' KB' : '-' }}</td>
    <td class="p-2" dir="ltr">{{ $b->verified_at ? substr((string) $b->verified_at, 0, 16) : '-' }}</td>
    <td class="p-2">
        @if ($b->status === 'ok')
        <div class="flex flex-wrap gap-1">
            <form method="POST" action="{{ route('admin.backups.verify', $b->id) }}">@csrf<button class="btn btn-light btn-sm">{{ \App\Support\LocalizedText::display('فحص') }}</button></form>
            <a class="btn btn-light btn-sm" href="{{ route('admin.backups.download', $b->id) }}">{{ \App\Support\LocalizedText::display('تنزيل') }}</a>
            @if ($canRestore)<a class="btn btn-danger btn-sm" href="{{ route('admin.backups.restore', $b->id) }}">{{ \App\Support\LocalizedText::display('استعادة…') }}</a>@endif
        </div>
        @endif
    </td>
</tr>
@empty<tr><td colspan="6" class="p-3 text-slate-500">{{ \App\Support\LocalizedText::display('لا توجد نسخ بعد.') }}</td></tr>@endforelse
</tbody></table></div>
@endsection
