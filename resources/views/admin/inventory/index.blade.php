@extends('layouts.app')
@section('title', 'المخزون')
@section('width', 'max-w-6xl')
@section('content')
@php($sel = 'w-full rounded border border-slate-300 bg-white p-2')
<div class="mb-3 flex items-center justify-between"><h1 class="text-xl font-bold">المخزون</h1>
    <a class="btn btn-light btn-sm" href="{{ route('admin.inventory.movements') }}">سجل الحركات</a></div>

@if (count($low) || $expiring->count())
<div class="mb-4 rounded bg-amber-100 p-3 text-amber-900">
    @foreach ($low as $row)<div>مخزون منخفض: <b>{{ $row['item']->name }}</b> ({{ $row['total'] }})</div>@endforeach
    @foreach ($expiring as $b)<div>تنتهي {{ substr((string) $b->expires_on, 0, 10) }}: {{ $b->item_name }} / {{ $b->warehouse_name }} / دفعة {{ $b->batch_no }} ({{ $b->quantity }})</div>@endforeach
</div>
@endif

<div class="mb-6 overflow-x-auto card !p-0">
<table class="w-full text-sm">
    <thead class="bg-slate-100"><tr><th class="p-2 text-right">المستودع</th><th class="p-2 text-right">الصنف</th><th class="p-2 text-right">الدفعة</th><th class="p-2 text-right">الانتهاء</th><th class="p-2 text-right">الكمية</th><th class="p-2 text-right">الحالة</th>@if ($canManage)<th class="p-2"></th>@endif</tr></thead>
    <tbody>
    @forelse ($batches as $b)
        <tr class="border-t"><td class="p-2">{{ $b->warehouse_name }}</td><td class="p-2">{{ $b->item_name }}</td><td class="p-2" dir="ltr">{{ $b->batch_no }}</td>
            <td class="p-2">{{ $b->expires_on ? substr((string) $b->expires_on, 0, 10) : '-' }}</td><td class="p-2">{{ $b->quantity }} {{ $b->unit }}</td>
            <td class="p-2">{{ ['ok' => 'سليم', 'damaged' => 'تالف', 'expired' => 'منتهي'][$b->status] ?? $b->status }}</td>
            @if ($canManage)<td class="p-2">
                @if ($b->status === 'ok')
                <details><summary class="cursor-pointer text-emerald-700">إجراءات</summary>
                    <form method="POST" action="{{ route('admin.inventory.adjust') }}" class="mt-1 flex gap-1">@csrf<input type="hidden" name="batch_id" value="{{ $b->id }}">
                        <input name="delta" placeholder="± الكمية" class="w-24 rounded border p-1" dir="ltr"><input name="reason" placeholder="السبب" class="rounded border p-1"><button class="btn btn-dark btn-sm">طلب تعديل</button></form>
                    <form method="POST" action="{{ route('admin.inventory.writeoff') }}" class="mt-1 flex gap-1" onsubmit="return confirm('إخراج الدفعة؟')">@csrf<input type="hidden" name="batch_id" value="{{ $b->id }}">
                        <select name="kind" class="rounded border p-1"><option value="damaged">تالف</option><option value="expired">منتهي</option></select><input name="reason" placeholder="السبب" class="rounded border p-1"><button class="btn btn-danger btn-sm">إخراج</button></form>
                </details>@endif</td>@endif</tr>
    @empty
        <tr><td class="p-3 text-slate-500" colspan="7">لا يوجد مخزون بعد. أضف مستودعاً وصنفاً ثم استلم كمية.</td></tr>
    @endforelse
    </tbody>
</table>
</div>

@if ($canManage)
<div class="grid gap-4 md:grid-cols-2">
    <form method="POST" action="{{ route('admin.inventory.warehouses') }}" class="space-y-2 card">@csrf<h2 class="font-bold">مستودع جديد</h2>
        <x-field name="name" label="الاسم" required /><x-field name="code" label="الرمز" dir="ltr" required />
        <label class="block text-sm">مركز التوزيع المرتبط (يُخصم منه عند التسليم)</label>
        <select name="center_id" class="{{ $sel }}"><option value="">بدون</option>@foreach ($centers as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select>
        <button class="btn btn-primary">إضافة</button></form>

    <form method="POST" action="{{ route('admin.inventory.items') }}" class="space-y-2 card">@csrf<h2 class="font-bold">صنف جديد</h2>
        <x-field name="name" label="الاسم" required /><x-field name="code" label="الرمز" dir="ltr" required /><x-field name="unit" label="الوحدة" />
        <x-field name="low_stock_threshold" label="حد التنبيه (مخزون منخفض)" type="number" step="0.01" dir="ltr" />
        <label class="block text-sm">نوع المساعدة المرتبط (يُخصم عند تسليمه)</label>
        <select name="aid_type_id" class="{{ $sel }}"><option value="">بدون</option>@foreach ($aidTypes as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select>
        <button class="btn btn-primary">إضافة</button></form>

    <form method="POST" action="{{ route('admin.inventory.receive') }}" class="space-y-2 card">@csrf<h2 class="font-bold">استلام مخزون</h2>
        <select name="warehouse_id" class="{{ $sel }}">@foreach ($warehouses as $w)<option value="{{ $w->id }}">{{ $w->name }}</option>@endforeach</select>
        <select name="stock_item_id" class="{{ $sel }}">@foreach ($items as $i)<option value="{{ $i->id }}">{{ $i->name }}</option>@endforeach</select>
        <x-field name="quantity" label="الكمية" type="number" step="0.01" dir="ltr" required /><x-field name="batch_no" label="رقم الدفعة" dir="ltr" /><x-field name="expires_on" label="تاريخ الانتهاء" type="date" />
        <button class="btn btn-primary">استلام</button></form>

    <form method="POST" action="{{ route('admin.inventory.issue') }}" class="space-y-2 card">@csrf<h2 class="font-bold">صرف (الأقرب انتهاءً أولاً)</h2>
        <select name="warehouse_id" class="{{ $sel }}">@foreach ($warehouses as $w)<option value="{{ $w->id }}">{{ $w->name }}</option>@endforeach</select>
        <select name="stock_item_id" class="{{ $sel }}">@foreach ($items as $i)<option value="{{ $i->id }}">{{ $i->name }}</option>@endforeach</select>
        <x-field name="quantity" label="الكمية" type="number" step="0.01" dir="ltr" required /><x-field name="reason" label="السبب" required />
        <button class="btn btn-primary">صرف</button></form>

    <form method="POST" action="{{ route('admin.inventory.transfer') }}" class="space-y-2 card">@csrf<h2 class="font-bold">نقل بين مستودعين</h2>
        <select name="warehouse_id" class="{{ $sel }}">@foreach ($warehouses as $w)<option value="{{ $w->id }}">من: {{ $w->name }}</option>@endforeach</select>
        <select name="to_warehouse_id" class="{{ $sel }}">@foreach ($warehouses as $w)<option value="{{ $w->id }}">إلى: {{ $w->name }}</option>@endforeach</select>
        <select name="stock_item_id" class="{{ $sel }}">@foreach ($items as $i)<option value="{{ $i->id }}">{{ $i->name }}</option>@endforeach</select>
        <x-field name="quantity" label="الكمية" type="number" step="0.01" dir="ltr" required />
        <button class="btn btn-primary">نقل</button></form>

    <form method="POST" action="{{ route('admin.inventory.reserve') }}" class="space-y-2 card">@csrf<h2 class="font-bold">حجز لحملة</h2>
        <select name="campaign_id" class="{{ $sel }}">@foreach ($campaigns as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select>
        <select name="warehouse_id" class="{{ $sel }}">@foreach ($warehouses as $w)<option value="{{ $w->id }}">{{ $w->name }}</option>@endforeach</select>
        <select name="stock_item_id" class="{{ $sel }}">@foreach ($items as $i)<option value="{{ $i->id }}">{{ $i->name }}</option>@endforeach</select>
        <x-field name="quantity" label="الكمية" type="number" step="0.01" dir="ltr" required />
        <button class="btn btn-primary">حجز</button></form>

    <form method="POST" action="{{ route('admin.inventory.warehouse.users') }}" class="space-y-2 card">@csrf<h2 class="font-bold">تقييد موظف بمستودع</h2>
        <select name="warehouse_id" class="{{ $sel }}">@foreach ($warehouses as $w)<option value="{{ $w->id }}">{{ $w->name }}</option>@endforeach</select>
        <x-field name="login" label="اسم المستخدم أو البريد" dir="ltr" required />
        <p class="text-xs text-slate-500">الموظف المقيّد يرى المستودعات المعيّنة له فقط. غير المقيّد يرى الكل.</p>
        <button class="btn btn-primary">تعيين</button></form>
</div>
@endif

@if ($reservations->count())
<h2 class="mt-6 mb-2 font-bold">الحجوزات الفعّالة</h2>
@foreach ($reservations as $x)
<div class="mb-1 flex items-center justify-between rounded bg-white p-2 shadow"><span>{{ $x->campaign_name }} · {{ $x->item_name }} · {{ $x->warehouse_name }} · {{ $x->quantity }}</span>
    @if ($canManage)<form method="POST" action="{{ route('admin.inventory.release', $x->id) }}">@csrf<button class="rounded bg-slate-200 px-2 text-sm">فك الحجز</button></form>@endif</div>
@endforeach
@endif
@endsection
