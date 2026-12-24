@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('المخزون'))
@section('width', 'max-w-6xl')
@section('content')
@php($sel = 'w-full rounded border border-slate-300 bg-white p-2')
<x-page-heading :title="__('المخزون')"><x-slot:actions><a class="btn btn-light btn-sm" href="{{ route('admin.inventory.movements') }}">{{ \App\Support\LocalizedText::display('سجل الحركات') }}</a></x-slot:actions></x-page-heading>

@if (count($low) || $expiring->count())
<div class="mb-4 rounded bg-amber-100 p-3 text-amber-900">
    @foreach ($low as $row)<div>{{ \App\Support\LocalizedText::display('مخزون منخفض') }}: <b>{{ $row['item']->name }}</b> ({{ $row['total'] }})</div>@endforeach
    @foreach ($expiring as $b)<div>{{ \App\Support\LocalizedText::display('تنتهي') }} {{ substr((string) $b->expires_on, 0, 10) }}: {{ $b->item_name }} / {{ $b->warehouse_name }} / {{ \App\Support\LocalizedText::display('دفعة') }} {{ $b->batch_no }} ({{ $b->quantity }})</div>@endforeach
</div>
@endif

<form method="GET" class="card filter-bar">
    <label class="min-w-0 flex-1">{{ __('الصنف أو رقم الدفعة') }}<input class="mt-1 w-full" name="q" value="{{ request('q') }}"></label>
    <label>{{ __('المستودع') }}<select name="warehouse" class="mt-1 block w-full"><option value="">{{ __('كل المستودعات') }}</option>
        @foreach ($warehouses as $warehouse)<option value="{{ $warehouse->id }}" @selected(request('warehouse') === $warehouse->id)>{{ $warehouse->name }}</option>@endforeach
    </select></label>
    <label>{{ __('الترتيب') }}<select name="sort" class="mt-1 block w-full">
        @foreach (['item' => 'الصنف', 'quantity' => 'الكمية', 'expiry' => 'الانتهاء'] as $key => $label)<option value="{{ $key }}" @selected(request('sort') === $key)>{{ __($label) }}</option>@endforeach
    </select></label>
    <button class="btn btn-primary">{{ __('تطبيق') }}</button>
</form>
<div class="data-panel">
<table class="w-full text-sm">
    <thead class="bg-slate-100"><tr><th class="p-2 text-start">{{ \App\Support\LocalizedText::display('المستودع') }}</th><th class="p-2 text-start">{{ \App\Support\LocalizedText::display('الصنف') }}</th><th class="p-2 text-start">{{ \App\Support\LocalizedText::display('الدفعة') }}</th><th class="p-2 text-start">{{ \App\Support\LocalizedText::display('الانتهاء') }}</th><th class="p-2 text-start">{{ \App\Support\LocalizedText::display('الكمية') }}</th><th class="p-2 text-start">{{ \App\Support\LocalizedText::display('الحالة') }}</th>@if ($canManage)<th class="p-2"></th>@endif</tr></thead>
    <tbody>
    @forelse ($batches as $b)
        <tr class="border-t"><td class="p-2">{{ $b->warehouse_name }}</td><td class="p-2">{{ $b->item_name }}</td><td class="p-2" dir="ltr">{{ $b->batch_no }}@if ($b->supplier_lot)<small class="block">{{ __('رقم دفعة المورد') }} · {{ $b->supplier_lot }}</small>@endif</td>
            <td class="p-2">{{ $b->expires_on ? substr((string) $b->expires_on, 0, 10) : '-' }}</td><td class="p-2">{{ $b->quantity }} {{ $b->unit }}</td>
            <td class="p-2">{{ ['ok' => \App\Support\LocalizedText::display('سليم'), 'damaged' => \App\Support\LocalizedText::display('تالف'), 'expired' => \App\Support\LocalizedText::display('منتهي')][$b->status] ?? $b->status }}</td>
            @if ($canManage)<td class="p-2">
                @if ($b->status === 'ok')
                <details><summary class="cursor-pointer text-emerald-700">{{ \App\Support\LocalizedText::display('إجراءات') }}</summary>
                    <form method="POST" action="{{ route('admin.inventory.adjust') }}" class="mt-1 flex gap-1">@csrf<input type="hidden" name="batch_id" value="{{ $b->id }}">
                        <input name="delta" placeholder="± {{ \App\Support\LocalizedText::display('الكمية') }}" class="w-24 rounded border p-1" dir="ltr"><input name="reason" placeholder="{{ \App\Support\LocalizedText::display('السبب') }}" class="rounded border p-1"><button class="btn btn-dark btn-sm">{{ \App\Support\LocalizedText::display('طلب تعديل') }}</button></form>
                    <form method="POST" action="{{ route('admin.inventory.writeoff') }}" class="mt-1 flex gap-1" data-confirm="{{ __('إخراج الدفعة؟') }}">@csrf<input type="hidden" name="batch_id" value="{{ $b->id }}">
                        <select name="kind" class="rounded border p-1"><option value="damaged">{{ \App\Support\LocalizedText::display('تالف') }}</option><option value="expired">{{ \App\Support\LocalizedText::display('منتهي') }}</option></select><input name="reason" placeholder="{{ \App\Support\LocalizedText::display('السبب') }}" class="rounded border p-1"><button class="btn btn-danger btn-sm">{{ \App\Support\LocalizedText::display('إخراج') }}</button></form>
                </details>@endif</td>@endif</tr>
    @empty
        <tr><td class="p-3 text-slate-500" colspan="7">{{ \App\Support\LocalizedText::display('لا يوجد مخزون بعد. أضف مستودعاً وصنفاً ثم استلم كمية.') }}</td></tr>
    @endforelse
    </tbody>
</table>
</div>
<div class="mb-6 mt-3">{{ $batches->links() }}</div>

@if ($canManage)
<div class="module-grid">
    <x-action-drawer :label="\App\Support\LocalizedText::display('مستودع جديد')" :open="$errors->any()"><form method="POST" action="{{ route('admin.inventory.warehouses') }}" class="space-y-3">@csrf
        <x-field name="name" label="{{ \App\Support\LocalizedText::display('الاسم') }}" required />
        <label class="block text-sm">{{ \App\Support\LocalizedText::display('مركز التوزيع المرتبط (يُخصم منه عند التسليم') }})</label>
        <select name="center_id" class="{{ $sel }}"><option value="">{{ \App\Support\LocalizedText::display('بدون') }}</option>@foreach ($centers as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select>
        <button class="btn btn-primary">{{ \App\Support\LocalizedText::display('إضافة') }}</button></form></x-action-drawer>

    <x-action-drawer :label="\App\Support\LocalizedText::display('صنف جديد')" :open="$errors->any()"><form method="POST" action="{{ route('admin.inventory.items') }}" class="space-y-3">@csrf
        <x-field name="name" label="{{ \App\Support\LocalizedText::display('الاسم') }}" required /><x-field name="unit" label="{{ \App\Support\LocalizedText::display('الوحدة') }}" />
        <x-field name="low_stock_threshold" label="{{ \App\Support\LocalizedText::display('حد التنبيه (مخزون منخفض') }})" type="number" step="0.01" dir="ltr" />
        <x-stock-catalog-fields />
        <button class="btn btn-primary">{{ \App\Support\LocalizedText::display('إضافة') }}</button></form></x-action-drawer>

    <x-action-drawer :label="__('تعديل أصناف المخزون')">
        @foreach ($items as $item)
            <details class="mb-2 rounded border p-2">
                <summary>{{ $item->name }} <bdi>{{ $item->code }}</bdi></summary>
                <form method="POST" action="{{ route('admin.inventory.items.update',$item->id) }}" class="mt-2 grid gap-2 sm:grid-cols-2">
                    @csrf @method('PATCH')
                    <x-field name="name" :id="'item-ar-'.$item->id" :label="__('الاسم بالعربية')" :value="$item->name" required />
                    <x-field name="unit" :id="'item-unit-'.$item->id" :label="__('الوحدة')" :value="$item->unit" required />
                    <x-stock-catalog-fields :item="$item" />
                    <button class="btn btn-primary">{{ __('حفظ') }}</button>
                </form>
            </details>
        @endforeach
    </x-action-drawer>
    <x-action-drawer :label="\App\Support\LocalizedText::display('استلام مخزون')" :open="$errors->any()"><form method="POST" action="{{ route('admin.inventory.receive') }}" data-existing-batches="{{ route('admin.inventory.receipt-batches') }}" class="space-y-3">@csrf
        <select name="warehouse_id" class="{{ $sel }}">@foreach ($warehouses as $w)<option value="{{ $w->id }}">{{ $w->name }}</option>@endforeach</select>
        <select name="stock_item_id" class="{{ $sel }}">@foreach ($items as $i)<option value="{{ $i->id }}">{{ $i->name }}</option>@endforeach</select>
        <x-field name="quantity" label="{{ \App\Support\LocalizedText::display('الكمية') }}" type="number" step="0.01" dir="ltr" required /><x-field name="received_on" :label="__('تاريخ الاستلام')" type="date" :max="\App\Support\OperationalDate::today()" />
        <details><summary>{{ __('استلام ضمن دفعة موجودة') }}</summary>
            <input type="search" data-batch-search class="my-2 w-full" aria-label="{{ __('بحث في الدفعات') }}" placeholder="{{ __('بحث في الدفعات') }}">
            <select name="batch_id" data-initial="{{ old('batch_id') }}" aria-label="{{ __('الدفعة') }}" class="w-full"><option value="">{{ __('دفعة جديدة') }}</option></select>
            <p data-batch-status hidden>{{ __('تعذر تحميل الدفعات.') }}</p>
        </details>
        <x-field name="supplier_lot" :label="__('رقم دفعة المورد')" maxlength="60" />
        <x-field name="produced_on" :label="__('تاريخ الإنتاج')" type="date" :max="\App\Support\OperationalDate::today()" />
        <x-field name="expires_on" :label="__('تاريخ الانتهاء')" type="date" expiry />
        <button class="btn btn-primary">{{ \App\Support\LocalizedText::display('استلام') }}</button></form></x-action-drawer>

    <x-action-drawer :label="__('صرف المخزون')" :open="$errors->any()"><form method="POST" action="{{ route('admin.inventory.issue') }}" class="space-y-3">@csrf
        <p class="text-sm text-slate-600">{{ \App\Support\LocalizedText::display('صرف (الأقرب انتهاءً أولاً') }})</p>
        <select name="warehouse_id" class="{{ $sel }}">@foreach ($warehouses as $w)<option value="{{ $w->id }}">{{ $w->name }}</option>@endforeach</select>
        <select name="stock_item_id" class="{{ $sel }}">@foreach ($items as $i)<option value="{{ $i->id }}">{{ $i->name }}</option>@endforeach</select>
        <x-field name="quantity" label="{{ \App\Support\LocalizedText::display('الكمية') }}" type="number" step="0.01" dir="ltr" required /><x-field name="reason" label="{{ \App\Support\LocalizedText::display('السبب') }}" required />
        <button class="btn btn-primary">{{ \App\Support\LocalizedText::display('صرف') }}</button></form></x-action-drawer>

    <x-action-drawer :label="\App\Support\LocalizedText::display('نقل بين مستودعين')" :open="$errors->any()"><form method="POST" action="{{ route('admin.inventory.transfer') }}" class="space-y-3">@csrf
        <select name="warehouse_id" class="{{ $sel }}">@foreach ($warehouses as $w)<option value="{{ $w->id }}">{{ \App\Support\LocalizedText::display('من') }}: {{ $w->name }}</option>@endforeach</select>
        <select name="to_warehouse_id" class="{{ $sel }}">@foreach ($warehouses as $w)<option value="{{ $w->id }}">{{ \App\Support\LocalizedText::display('إلى') }}: {{ $w->name }}</option>@endforeach</select>
        <select name="stock_item_id" class="{{ $sel }}">@foreach ($items as $i)<option value="{{ $i->id }}">{{ $i->name }}</option>@endforeach</select>
        <x-field name="quantity" label="{{ \App\Support\LocalizedText::display('الكمية') }}" type="number" step="0.01" dir="ltr" required />
        <button class="btn btn-primary">{{ \App\Support\LocalizedText::display('نقل') }}</button></form></x-action-drawer>

    <x-action-drawer :label="\App\Support\LocalizedText::display('حجز لحملة')" :open="$errors->any()"><form method="POST" action="{{ route('admin.inventory.reserve') }}" class="space-y-3">@csrf
        <select name="campaign_id" class="{{ $sel }}">@foreach ($campaigns as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select>
        <select name="warehouse_id" class="{{ $sel }}">@foreach ($warehouses as $w)<option value="{{ $w->id }}">{{ $w->name }}</option>@endforeach</select>
        <select name="stock_item_id" class="{{ $sel }}">@foreach ($items as $i)<option value="{{ $i->id }}">{{ $i->name }}</option>@endforeach</select>
        <x-field name="quantity" label="{{ \App\Support\LocalizedText::display('الكمية') }}" type="number" step="0.01" dir="ltr" required />
        <button class="btn btn-primary">{{ \App\Support\LocalizedText::display('حجز') }}</button></form></x-action-drawer>

    <x-action-drawer :label="\App\Support\LocalizedText::display('تقييد موظف بمستودع')" :open="$errors->any()"><form method="POST" action="{{ route('admin.inventory.warehouse.users') }}" class="space-y-3">@csrf
        <select name="warehouse_id" class="{{ $sel }}">@foreach ($warehouses as $w)<option value="{{ $w->id }}">{{ $w->name }}</option>@endforeach</select>
        <x-field name="login" label="{{ \App\Support\LocalizedText::display('اسم المستخدم أو البريد') }}" dir="ltr" required />
        <p class="text-xs text-slate-500">{{ \App\Support\LocalizedText::display('الموظف المقيّد يرى المستودعات المعيّنة له فقط. غير المقيّد يرى الكل.') }}</p>
        <button class="btn btn-primary">{{ \App\Support\LocalizedText::display('تعيين') }}</button></form></x-action-drawer>
</div>
@endif

@if ($reservations->count())
<h2 class="mt-6 mb-2 font-bold">{{ \App\Support\LocalizedText::display('الحجوزات الفعّالة') }}</h2>
@foreach ($reservations as $x)
<div class="mb-1 flex items-center justify-between rounded bg-white p-2 shadow"><span>{{ $x->campaign_name }} · {{ $x->item_name }} · {{ $x->warehouse_name }} · {{ $x->quantity }}</span>
    @if ($canManage)<form method="POST" action="{{ route('admin.inventory.release', $x->id) }}">@csrf<button class="rounded bg-slate-200 px-2 text-sm">{{ \App\Support\LocalizedText::display('فك الحجز') }}</button></form>@endif</div>
@endforeach
<div class="mt-3">{{ $reservations->links() }}</div>
@endif
@endsection
