@extends('layouts.app')
@section('title', $center->name)
@section('width', 'max-w-5xl')
@section('content')
<x-back-link :href="route('admin.geo.index')" class="mb-2" />
<p class="mb-3">{{ __('موقع المركز') }} · {{ app(\App\Modules\Geo\Services\AddressService::class)->label($center->area_id,$center->address) ?: __('مراكز تحتاج إلى تحديد موقع') }}</p>
<h1 class="mb-1">{{ $center->name }} <span class="text-base text-slate-500" dir="ltr">{{ $center->code }}</span></h1>
<p class="mb-4 text-sm text-slate-600">{{ \App\Support\LocalizedText::display('عرض للقراءة فقط.') }} {{ $center->phone }} {{ $center->operating_hours ? '· ' . $center->operating_hours : '' }}</p>

<div class="mb-4 grid gap-3 sm:grid-cols-3">
    <div class="card"><div class="stat">{{ $staff->where('is_active', true)->count() }}</div><div class="text-sm">{{ \App\Support\LocalizedText::display('موظفون فعّالون') }}</div></div>
    <div class="card"><div class="stat">{{ $deliveries }}</div><div class="text-sm">{{ \App\Support\LocalizedText::display('عمليات تسليم') }}</div></div>
    <div class="card"><div class="text-sm">{{ \App\Support\LocalizedText::display('الاستحقاقات') }}</div>@forelse ($byStatus as $label => $n)<div>{{ $label }}: <b>{{ $n }}</b></div>@empty<x-empty class="!p-2">{{ \App\Support\LocalizedText::display('لا شيء بعد') }}</x-empty>@endforelse</div>
</div>

<h2 class="mb-2">{{ \App\Support\LocalizedText::display('الموظفون') }}</h2>
<x-table stack class="mb-4">
    <thead class="bg-slate-50"><tr><th class="p-2">{{ \App\Support\LocalizedText::display('الاسم') }}</th><th class="p-2">{{ \App\Support\LocalizedText::display('الدور') }}</th><th class="p-2">{{ \App\Support\LocalizedText::display('الحالة') }}</th></tr></thead>
    <tbody>@foreach ($staff as $m)
        <tr class="border-t"><td class="p-2" data-label="{{ \App\Support\LocalizedText::display('الاسم') }}">{{ $m->user->name }}</td><td class="p-2" data-label="{{ \App\Support\LocalizedText::display('الدور') }}">{{ \App\Support\LocalizedText::display($m->role->name) }}</td>
            <td class="p-2" data-label="{{ \App\Support\LocalizedText::display('الحالة') }}"><x-badge :tone="$m->is_active ? 'green' : 'slate'">{{ $m->is_active ? \App\Support\LocalizedText::display('فعّال') : \App\Support\LocalizedText::display('موقوف') }}</x-badge></td></tr>
    @endforeach</tbody>
</x-table>

<h2 class="mb-2">{{ \App\Support\LocalizedText::display('المخزون') }}</h2>
@forelse ($stock as $s)<div class="border-b py-1 text-sm">{{ $s->name }}: {{ \App\Support\Labels::qty($s->qty) }} {{ $s->unit }}</div>@empty<x-empty>{{ \App\Support\LocalizedText::display('لا مخزون مسجّل لهذا المركز.') }}</x-empty>@endforelse

<h2 class="mb-2 mt-4">{{ \App\Support\LocalizedText::display('آخر النشاط') }}</h2>
@forelse ($activity as $x)<div class="border-b py-1 text-sm">{{ \App\Support\Labels::action($x->action) }} - {{ $x->who ?? \App\Support\LocalizedText::display('النظام') }} - {{ $x->created_at }}</div>@empty<x-empty>{{ \App\Support\LocalizedText::display('لا نشاط مسجّل.') }}</x-empty>@endforelse
@endsection
