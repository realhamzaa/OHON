@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display($rep['title']))
@section('width', 'max-w-6xl')
@section('content')
<x-back-link :href="route('admin.reports.index')" class="mb-2 print:hidden" />
@if (in_array($key, ['movements','audit','imports']) && count($rep['rows']) >= ($key === 'movements' ? 1000 : 500))
    <p class="mb-2 text-sm print:hidden">{{ __('تعرض المعاينة أحدث :limit سجل. يشمل التصدير جميع النتائج المطابقة.', ['limit' => count($rep['rows'])]) }}</p>
@endif
<div class="mb-3 flex flex-wrap items-center justify-between gap-2 print:hidden">
    <h1 class="text-xl font-bold">{{ \App\Support\LocalizedText::display($rep['title']) }}</h1>
    <div class="flex gap-2">
        <form method="POST" action="{{ route('admin.exports.report', $key) }}">
            @csrf
            @foreach ($filters as $field => $value)
                @if ($value !== null)<input type="hidden" name="{{ $field }}" value="{{ $value }}">@endif
            @endforeach
            <button class="btn btn-light btn-sm">{{ __('تجهيز الملف') }} CSV</button>
        </form>
        <a class="btn btn-light btn-sm" href="{{ route('admin.exports.index') }}">{{ __('ملفات التصدير') }}</a>
        @if ($canDoc ?? false)
        <form method="POST" action="{{ route('admin.documents.report') }}" class="inline" data-confirm="{{ __('إصدار وثيقة رسمية برقم وبصمة من هذا التقرير؟') }}">@csrf<input type="hidden" name="key" value="{{ $key }}">
            @foreach ($filters as $fk => $fv)@if ($fv !== null && $fv !== '')<input type="hidden" name="{{ $fk }}" value="{{ $fv }}">@endif @endforeach
            <button class="btn btn-primary btn-sm">{{ \App\Support\LocalizedText::display('إصدار وثيقة رسمية') }}</button></form>
        @endif
        <button onclick="window.print()" class="rounded bg-slate-800 px-3 py-1 text-sm text-white">{{ \App\Support\LocalizedText::display('طباعة') }} / PDF</button>
    </div>
</div>
<form method="GET" class="mb-3 flex flex-wrap items-end gap-2 print:hidden">
    @if ($key === 'centers')
        <select name="campaign_id" class="rounded border p-2"><option value="">{{ \App\Support\LocalizedText::display('كل الحملات') }}</option>@foreach (($campaigns ?? []) as $c)<option value="{{ $c->id }}" @selected(($filters['campaign_id'] ?? '') === $c->id)>{{ $c->name }}</option>@endforeach</select>
        <x-select name="area_id" :label="__('موقع المركز')" :options="$centerAreas" :value="$filters['area_id'] ?? null" :placeholder="__('الكل')" />
    @elseif ($key === 'assistance')
        <input name="national_id" value="{{ $filters['national_id'] ?? '' }}" placeholder="{{ \App\Support\LocalizedText::display('رقم الهوية') }}" dir="ltr" class="rounded border p-2">
    @elseif ($key === 'movements')
        <x-field name="from" type="date" :label="__('من تاريخ')" :value="$filters['from'] ?? null" />
        <x-field name="to" type="date" :label="__('إلى تاريخ')" :value="$filters['to'] ?? null" />
    @elseif ($key === 'audit')
        <input name="action" value="{{ $filters['action'] ?? '' }}" placeholder="{{ \App\Support\LocalizedText::display('بداية اسم الإجراء مثل') }} stock" dir="ltr" class="rounded border p-2">
    @endif
    @if (in_array($key, ['centers', 'assistance', 'movements', 'audit']))<button class="btn btn-primary">{{ \App\Support\LocalizedText::display('تطبيق') }}</button>@endif
</form>
<div class="data-panel">
<table class="w-full text-sm">
    <thead class="bg-slate-100"><tr>@foreach ($rep['columns'] as $c)<th class="p-2 text-start">{{ \App\Support\LocalizedText::display($c) }}</th>@endforeach</tr></thead>
    <tbody>
    @forelse ($rep['rows'] as $row)
        <tr class="border-t">@foreach ($row as $cell)<td class="p-2">{{ $cell }}</td>@endforeach</tr>
    @empty
        <tr><td class="p-3 text-slate-500" colspan="{{ count($rep['columns']) }}">{{ \App\Support\LocalizedText::display('لا توجد بيانات.') }}</td></tr>
    @endforelse
    </tbody>
</table>
</div>
@endsection
