@extends('layouts.app')
@section('title', 'نقطة التوزيع')
@section('content')
<h1 class="mb-1">نقطة التوزيع</h1>
<p class="mb-4 text-slate-500">اختر الحملة والمركز للبدء</p>
@forelse ($options as $o)
    <a href="{{ route('pos.screen', [$o['campaign'], $o['center']]) }}" class="card mb-3 flex items-center justify-between !p-5 transition hover:ring-emerald-400 active:bg-emerald-50">
        <div>
            <div class="text-lg font-bold">{{ $o['campaign']->name }}</div>
            <div class="text-slate-600">📍 {{ $o['center']->name }}</div>
        </div>
        <span class="text-2xl text-emerald-700" aria-hidden="true">‹</span>
    </a>
@empty
    <p class="empty">لا توجد حملة نشطة أو لا تملك صلاحية التوزيع في أي مركز.</p>
@endforelse
@endsection
