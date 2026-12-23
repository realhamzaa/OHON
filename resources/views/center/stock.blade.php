@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('مخزون المركز'))
@section('width', 'max-w-3xl')
@section('content')
<x-page-heading :title="__('مخزون المركز')" :description="$center->name" />
<div class="data-panel"><table class="w-full text-start text-sm">
    <thead class="bg-slate-50"><tr><th class="p-2">{{ \App\Support\LocalizedText::display('الصنف') }}</th><th class="p-2">{{ \App\Support\LocalizedText::display('الكمية') }}</th><th class="p-2">{{ \App\Support\LocalizedText::display('الوحدة') }}</th></tr></thead>
    <tbody>
    @forelse ($rows as $x)
        <tr class="border-t"><td class="p-2">{{ $x->name }}</td><td class="p-2">{{ \App\Support\Labels::qty($x->qty) }} @if ((float) $x->qty <= (float) $x->low && (float) $x->low > 0)<span class="text-amber-700">({{ \App\Support\LocalizedText::display('منخفض') }})</span>@endif</td><td class="p-2">{{ $x->unit }}</td></tr>
    @empty
        <tr><td colspan="3" class="empty p-4">{{ \App\Support\LocalizedText::display('لا يوجد مخزون مسجّل لمستودعات هذا المركز.') }}</td></tr>
    @endforelse
    </tbody>
</table></div>
<p class="mt-2 text-xs text-slate-500">{{ \App\Support\LocalizedText::display('للعرض فقط. إدخال وتعديل المخزون يتم من الإدارة المركزية.') }}</p>
@endsection
