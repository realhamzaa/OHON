@extends('layouts.app')
@section('title', 'مخزون المركز')
@section('width', 'max-w-3xl')
@section('content')
<h1 class="mb-3 text-xl font-bold">مخزون {{ $center->name }}</h1>
<div class="overflow-x-auto card !p-0"><table class="w-full text-right text-sm">
    <thead class="bg-slate-50"><tr><th class="p-2">الصنف</th><th class="p-2">الكمية</th><th class="p-2">الوحدة</th></tr></thead>
    <tbody>
    @forelse ($rows as $x)
        <tr class="border-t"><td class="p-2">{{ $x->name }}</td><td class="p-2">{{ \App\Support\Labels::qty($x->qty) }} @if ((float) $x->qty <= (float) $x->low && (float) $x->low > 0)<span class="text-amber-700">(منخفض)</span>@endif</td><td class="p-2">{{ $x->unit }}</td></tr>
    @empty
        <tr><td colspan="3" class="empty p-4">لا يوجد مخزون مسجّل لمستودعات هذا المركز.</td></tr>
    @endforelse
    </tbody>
</table></div>
<p class="mt-2 text-xs text-slate-500">للعرض فقط. إدخال وتعديل المخزون يتم من الإدارة المركزية.</p>
@endsection
