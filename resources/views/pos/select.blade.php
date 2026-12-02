@extends('layouts.app')
@section('title', 'نقطة التوزيع')
@section('content')
<h1 class="mb-4 text-xl font-bold">اختر الحملة والمركز</h1>
@forelse ($options as $o)
    <a href="{{ route('pos.screen', [$o['campaign'], $o['center']]) }}"
       class="mb-3 block rounded-lg bg-white p-4 shadow active:bg-slate-50">
        <div class="text-lg font-semibold">{{ $o['campaign']->name }}</div>
        <div class="text-slate-600">{{ $o['center']->name }}</div>
    </a>
@empty
    <p class="rounded bg-white p-4 shadow">لا توجد حملة نشطة أو لا تملك صلاحية التوزيع في أي مركز.</p>
@endforelse
@endsection
