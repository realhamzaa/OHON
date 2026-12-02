@extends('layouts.app')
@section('title', 'قوائم التوزيع')
@section('width', 'max-w-5xl')
@section('content')
<div class="mb-3 flex flex-wrap items-center justify-between gap-2">
    <h1 class="text-xl font-bold">قوائم التوزيع: {{ $c->name }}</h1>
    <a href="{{ route('admin.campaigns.show', $c) }}" class="text-emerald-800 underline">رجوع للحملة</a>
</div>
<form method="GET" class="mb-3 flex gap-2">
    <select name="center" class="rounded border border-slate-300 bg-white p-2"><option value="">كل المراكز</option>
        @foreach ($centers as $ce)<option value="{{ $ce->id }}" @selected($centerId === $ce->id)>{{ $ce->name }}</option>@endforeach</select>
    <button class="rounded bg-slate-800 px-4 text-white">عرض</button>
</form>
<div class="space-y-2">
@forelse ($list as $row)
    <div class="rounded-lg bg-white p-3 shadow">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div><b>{{ $row['label'] }}</b> <span class="rounded bg-slate-100 px-2 text-sm">{{ $statusAr[$row['e']->status] ?? $row['e']->status }}</span></div>
            <div class="text-sm">المركز: {{ $centers->firstWhere('id', $row['a']->center_id)->name ?? '?' }} {{ $row['a']->source === 'manual' ? '(يدوي)' : '' }}</div>
        </div>
        @if (in_array($c->status, ['preparing', 'approved', 'active']))
        <form method="POST" action="{{ route('admin.campaigns.reassign', [$c, $row['a']]) }}" class="mt-2 flex flex-wrap gap-2 text-sm">
            @csrf
            <select name="center_id" class="rounded border border-slate-300 bg-white p-1">@foreach ($centers as $ce)<option value="{{ $ce->id }}">{{ $ce->name }}</option>@endforeach</select>
            <input name="reason" placeholder="سبب النقل" class="rounded border border-slate-300 p-1">
            <button class="rounded bg-slate-200 px-2 py-1">نقل إلى مركز</button>
        </form>
        @endif
        @if (in_array($row['e']->status, ['open', 'partial']))
        <form method="POST" action="{{ route('admin.campaigns.close', [$c, $row['e']]) }}" class="mt-1 flex flex-wrap gap-2 text-sm" onsubmit="return confirm('إغلاق الاستحقاق دون تسليم كامل؟')">
            @csrf
            <input name="reason" placeholder="سبب إغلاق الاستحقاق" class="rounded border border-slate-300 p-1">
            <button class="rounded bg-red-100 px-2 py-1 text-red-800">إغلاق الاستحقاق</button>
        </form>
        @endif
    </div>
@empty <p class="rounded bg-white p-4 shadow">لا توجد توزيعات.</p> @endforelse
</div>
@endsection
