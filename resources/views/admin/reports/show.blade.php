@extends('layouts.app')
@section('title', $rep['title'])
@section('width', 'max-w-6xl')
@section('content')
<div class="mb-3 flex flex-wrap items-center justify-between gap-2 print:hidden">
    <h1 class="text-xl font-bold">{{ $rep['title'] }}</h1>
    <div class="flex gap-2">
        <a class="btn btn-light btn-sm" href="{{ route('admin.reports.show', ['key' => $key] + request()->query() + ['format' => 'csv']) }}">تنزيل CSV</a>
        @if ($canDoc ?? false)
        <form method="POST" action="{{ route('admin.documents.report') }}" class="inline" onsubmit="return confirm('إصدار وثيقة رسمية برقم وبصمة من هذا التقرير؟')">@csrf<input type="hidden" name="key" value="{{ $key }}">
            @foreach ($filters as $fk => $fv)@if ($fv !== null && $fv !== '')<input type="hidden" name="{{ $fk }}" value="{{ $fv }}">@endif @endforeach
            <button class="btn btn-primary btn-sm">إصدار وثيقة رسمية</button></form>
        @endif
        <button onclick="window.print()" class="rounded bg-slate-800 px-3 py-1 text-sm text-white">طباعة / PDF</button>
    </div>
</div>
<form method="GET" class="mb-3 flex flex-wrap items-end gap-2 print:hidden">
    @if ($key === 'centers')
        <select name="campaign_id" class="rounded border p-2"><option value="">كل الحملات</option>@foreach (($campaigns ?? []) as $c)<option value="{{ $c->id }}" @selected(($filters['campaign_id'] ?? '') === $c->id)>{{ $c->name }}</option>@endforeach</select>
    @elseif ($key === 'assistance')
        <input name="national_id" value="{{ $filters['national_id'] ?? '' }}" placeholder="رقم الهوية" dir="ltr" class="rounded border p-2">
    @elseif ($key === 'movements')
        <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="rounded border p-2"><input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="rounded border p-2">
    @elseif ($key === 'audit')
        <input name="action" value="{{ $filters['action'] ?? '' }}" placeholder="بداية اسم الإجراء مثل stock" dir="ltr" class="rounded border p-2">
    @endif
    @if (in_array($key, ['centers', 'assistance', 'movements', 'audit']))<button class="btn btn-primary">تطبيق</button>@endif
</form>
<div class="overflow-x-auto card !p-0">
<table class="w-full text-sm">
    <thead class="bg-slate-100"><tr>@foreach ($rep['columns'] as $c)<th class="p-2 text-right">{{ $c }}</th>@endforeach</tr></thead>
    <tbody>
    @forelse ($rep['rows'] as $row)
        <tr class="border-t">@foreach ($row as $cell)<td class="p-2">{{ $cell }}</td>@endforeach</tr>
    @empty
        <tr><td class="p-3 text-slate-500" colspan="{{ count($rep['columns']) }}">لا توجد بيانات.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
@endsection
