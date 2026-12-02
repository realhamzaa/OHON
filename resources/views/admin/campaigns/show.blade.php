@extends('layouts.app')
@section('title', $c->name)
@section('width', 'max-w-4xl')
@section('content')
<div class="space-y-4">
<div class="rounded-lg bg-white p-4 shadow">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-bold">{{ $c->name }} <span class="text-sm text-slate-500" dir="ltr">{{ $c->code }}</span></h1>
        <span class="rounded bg-slate-100 px-3 py-1">{{ $statusAr[$c->status] }}</span>
    </div>
    @if ($c->cancel_reason)<p class="mt-2 text-sm text-red-800">سبب الإلغاء: {{ $c->cancel_reason }}</p>@endif
    <div class="mt-3 flex flex-wrap gap-2">
        @foreach ($next as $to)
            <form method="POST" action="{{ route('admin.campaigns.status', $c) }}">@csrf<input type="hidden" name="to" value="{{ $to }}">
                <button class="rounded bg-slate-800 px-3 py-1 text-white">{{ $to === 'draft' ? 'إرجاع إلى مسودة' : 'انتقال إلى: '.$statusAr[$to] }}</button></form>
        @endforeach
        @if (in_array($c->status, ['draft', 'preparing', 'approved', 'active']))
            <form method="POST" action="{{ route('admin.campaigns.status', $c) }}" class="flex gap-1" onsubmit="return confirm('إلغاء الحملة؟')">@csrf<input type="hidden" name="to" value="cancelled">
                <input name="reason" placeholder="سبب الإلغاء" class="rounded border border-slate-300 p-1 text-sm"><button class="rounded bg-red-700 px-3 py-1 text-white">إلغاء الحملة</button></form>
        @endif
    </div>
</div>

<div class="rounded-lg bg-white p-4 shadow">
    <h2 class="mb-2 font-bold">بنود المساعدة</h2>
    @forelse ($items as $i)
        <div class="border-t py-2 text-sm">
            <b>{{ $allTypes[$i->aid_type_id]->name ?? '?' }}</b> ({{ $i->mode === 'household' ? 'للأسرة' : 'للفرد' }}):
            {{ $i->base_quantity }} + {{ $i->per_member_quantity }} لكل فرد
            @if ($i->eligibility_rules)<div class="text-slate-600">شروط: {{ json_encode($i->eligibility_rules, JSON_UNESCAPED_UNICODE) }}</div>@endif
        </div>
    @empty <p class="text-sm text-slate-500">لا توجد بنود بعد.</p> @endforelse

    @if (in_array($c->status, ['draft', 'preparing']))
    <form method="POST" action="{{ route('admin.campaigns.items', $c) }}" class="mt-3 space-y-2 border-t pt-3">
        @csrf
        <div class="grid gap-2 sm:grid-cols-4">
            <select name="aid_type_id" class="rounded border border-slate-300 bg-white p-2">@foreach ($aidTypes as $t)<option value="{{ $t->id }}">{{ $t->name }} ({{ $t->unit }})</option>@endforeach</select>
            <select name="mode" class="rounded border border-slate-300 bg-white p-2"><option value="household">للأسرة</option><option value="individual">للفرد</option></select>
            <input name="base_quantity" type="number" step="0.01" min="0" placeholder="الكمية الأساسية" class="rounded border border-slate-300 p-2">
            <input name="per_member_quantity" type="number" step="0.01" min="0" placeholder="لكل فرد إضافي" class="rounded border border-slate-300 p-2">
        </div>
        <details class="text-sm"><summary class="cursor-pointer">شروط الأهلية (اختياري)</summary>
            <div class="mt-2 space-y-2">
                <select name="area_ids[]" multiple size="4" class="w-full rounded border border-slate-300 bg-white p-2">@foreach ($areas as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select>
                <div class="grid gap-2 sm:grid-cols-3">
                    <input name="min_household_size" type="number" min="1" placeholder="أقل حجم أسرة" class="rounded border border-slate-300 p-2">
                    <input name="max_household_size" type="number" min="1" placeholder="أكبر حجم أسرة" class="rounded border border-slate-300 p-2">
                    <label><input type="checkbox" name="requires_household" value="1"> يجب أن يكون ضمن أسرة</label>
                </div></div></details>
        <button class="rounded bg-emerald-700 px-4 py-2 text-white">حفظ البند</button>
    </form>
    <form method="POST" action="{{ route('admin.aidtypes.store') }}" class="mt-3 grid gap-2 border-t pt-3 sm:grid-cols-4">
        @csrf
        <input name="name" placeholder="نوع مساعدة جديد" class="rounded border border-slate-300 p-2"><input name="code" placeholder="الرمز" dir="ltr" class="rounded border border-slate-300 p-2">
        <input name="unit" placeholder="الوحدة (سلة، لتر...)" class="rounded border border-slate-300 p-2"><button class="rounded bg-slate-800 px-4 py-2 text-white">إضافة نوع</button>
    </form>
    @endif
</div>

<div class="rounded-lg bg-white p-4 shadow">
    <h2 class="mb-2 font-bold">الاستحقاقات والتوزيع على المراكز</h2>
    <p class="text-sm">عدد الاستحقاقات: {{ $entitlementCount }} @foreach ($byStatus as $s => $n) · {{ $s }}: {{ $n }} @endforeach</p>
    <p class="text-sm">الموزّعة على مراكز: {{ $assigned }} @foreach ($perCenter as $cid => $n) · {{ $centers[$cid]->name ?? '?' }}: {{ $n }} @endforeach</p>
    <div class="mt-3 flex flex-wrap gap-2">
        @if ($c->status === 'preparing')
            <form method="POST" action="{{ route('admin.campaigns.entitlements', $c) }}">@csrf<button class="rounded bg-slate-800 px-3 py-2 text-white">توليد الاستحقاقات</button></form>
            <form method="POST" action="{{ route('admin.campaigns.assignments.generate', $c) }}">@csrf<button class="rounded bg-slate-800 px-3 py-2 text-white">توزيع على المراكز حسب العنوان</button></form>
        @endif
        <a href="{{ route('admin.campaigns.assignments', $c) }}" class="rounded bg-emerald-700 px-3 py-2 text-white">قوائم التوزيع</a>
    </div>
</div>
</div>
@endsection
