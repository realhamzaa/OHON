@extends('layouts.app')
@section('title', 'مركزي')
@section('width', 'max-w-4xl')
@section('content')
<h1 class="mb-1 text-xl font-bold">{{ $center->name }}</h1>
<p class="mb-4 text-sm text-slate-600">هذه الصفحات تعرض بيانات مركزك فقط. عدد الموظفين الفعّالين: {{ $staffCount }}</p>

<div class="mb-4 flex flex-wrap gap-2">
    <a class="btn btn-primary" href="{{ route('center.beneficiaries') }}">مستفيدو المركز</a>
    <a class="btn" href="{{ route('center.staff') }}">موظفو المركز</a>
    <a class="btn" href="{{ route('center.stock') }}">مخزون المركز</a>
    <a class="btn" href="{{ route('center.receipts') }}">تنزيل سجل التسليم (CSV)</a>
</div>

<h2 class="mb-2 font-bold">الحملات في هذا المركز</h2>
@forelse ($campaigns as $c)
    <div class="card mb-2">
        <div class="font-semibold">{{ $c['name'] }} <span class="text-sm text-slate-500">({{ $c['status'] }})</span></div>
        <div class="text-sm">عدد الاستحقاقات: {{ $c['total'] }}
            @foreach ($c['by'] as $label => $n) - {{ $label }}: {{ $n }} @endforeach
        </div>
    </div>
@empty
    <div class="empty">لا توجد استحقاقات موزّعة على هذا المركز بعد.</div>
@endforelse

<h2 class="mb-2 mt-4 font-bold">آخر عمليات التسليم</h2>
@forelse ($receipts as $x)
    <div class="border-b py-2 text-sm">{{ $x->recipient_name }}{{ $x->is_proxy ? ' (بالوكالة)' : '' }} - {{ $x->clerk ?? '' }} - {{ $x->created_at }}</div>
@empty
    <div class="empty">لا توجد عمليات تسليم بعد.</div>
@endforelse
@endsection
