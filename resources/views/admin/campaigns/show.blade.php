@extends('layouts.app')
@section('title', $c->name)
@section('width', 'max-w-4xl')
@section('content')
<x-back-link :href="route('admin.campaigns.index')" class="mb-2" />
<form method="POST" action="{{ route('admin.exports.campaign', $c->id) }}" class="mb-4 flex flex-wrap gap-2">
    @csrf
    <select name="format" aria-label="{{ __('الصيغة') }}"><option value="csv">CSV</option><option value="xlsx">Excel (XLSX)</option></select>
    <button class="btn btn-light">{{ __('تجهيز الملف') }}</button>
    <a class="btn btn-light" href="{{ route('admin.exports.index') }}">{{ __('ملفات التصدير') }}</a>
</form>
<div class="space-y-4">
@if (!in_array($c->status, ['closed', 'cancelled'], true) && app(\App\Modules\Access\Services\AccessService::class)->can(auth()->user(), $c->organization_id, 'campaigns.manage'))
    <x-action-drawer :label="__('تواريخ الحملة')">
        <form class="space-y-3" method="POST" action="{{ route('admin.campaigns.dates', $c) }}">
            @csrf @method('PATCH')
            <x-field name="starts_on" type="date" :label="__('تاريخ البداية')" :value="$c->starts_on?->toDateString()" />
            <x-field name="ends_on" type="date" :label="__('تاريخ النهاية')" :value="$c->ends_on?->toDateString()" />
            <button class="btn btn-primary">{{ __('حفظ') }}</button>
        </form>
    </x-action-drawer>
@endif
<div class="card">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-bold">{{ $c->name }} <span class="text-sm text-slate-500" dir="ltr">{{ $c->code }}</span></h1>
        <x-badge :tone="$c->status === 'active' ? 'success' : 'slate'">{{ __($statusAr[$c->status]) }}</x-badge>
    </div>
    @if ($c->cancel_reason)<p class="mt-2 text-sm text-red-800">{{ \App\Support\LocalizedText::display('سبب الإلغاء') }}: {{ $c->cancel_reason }}</p>@endif
    <div class="mt-3 flex flex-wrap gap-2">
        @foreach ($next as $to)
            <form method="POST" action="{{ route('admin.campaigns.status', $c) }}">@csrf<input type="hidden" name="to" value="{{ $to }}">
                <button class="btn btn-dark btn-sm">{{ $to === 'draft' ? __('إرجاع إلى مسودة') : \App\Support\LocalizedText::display('انتقال إلى: ').__($statusAr[$to]) }}</button></form>
        @endforeach
        @if (in_array($c->status, ['draft', 'preparing', 'approved', 'active']))
            <form method="POST" action="{{ route('admin.campaigns.status', $c) }}" class="flex gap-1" data-confirm="{{ __('إلغاء الحملة؟') }}">@csrf<input type="hidden" name="to" value="cancelled">
                <input name="reason" placeholder="{{ \App\Support\LocalizedText::display('سبب الإلغاء') }}" class="rounded border border-slate-300 p-1 text-sm"><button class="btn btn-danger btn-sm">{{ \App\Support\LocalizedText::display('إلغاء الحملة') }}</button></form>
        @endif
    </div>
</div>

<div class="card">
    <h2 class="mb-2 font-bold">{{ \App\Support\LocalizedText::display('بنود المساعدة') }}</h2>
    @forelse ($items as $i)
        @php($t = $allTypes[$i->aid_type_id] ?? null)
        @php($rules = \App\Support\Labels::rules($i->eligibility_rules, $areas->pluck('name', 'id')->all()))
        <div class="border-t py-2 text-sm">
            <b>{{ $t->name ?? \App\Support\LocalizedText::display('نوع محذوف') }}</b>
            <span class="text-slate-500">({{ $i->mode === 'household' ? \App\Support\LocalizedText::display('تُحسب للأسرة') : \App\Support\LocalizedText::display('تُحسب لكل فرد') }})</span>
            <div>{{ \App\Support\LocalizedText::display('الكمية') }}: {{ \App\Support\Labels::qty($i->base_quantity) }} {{ $t->unit ?? '' }}@if ((float) $i->per_member_quantity > 0) + {{ \App\Support\Labels::qty($i->per_member_quantity) }} {{ $t->unit ?? '' }} {{ \App\Support\LocalizedText::display('لكل فرد في الأسرة') }}@endif</div>
            @isset($i->eligibility_rules['tree'])
                <div class="mt-2">@include('admin.campaigns.rule-summary',['node'=>$i->eligibility_rules['tree']])</div>
            @endisset
            @foreach ($stockPlans->get($i->id,[]) as $plan)
                <p>{{ app()->isLocale('en') ? ($plan->name_en ?: $plan->name) : $plan->name }} · {{ __('الكمية المخططة') }} <bdi>{{ \App\Support\Labels::qty($plan->planned_quantity) }}</bdi> {{ $plan->unit }}</p>
            @endforeach
            @if ($rules)<div class="mt-1 flex flex-wrap gap-1">@foreach ($rules as $rl)<span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-700">{{ $rl }}</span>@endforeach</div>@elseif (empty($i->eligibility_rules['tree']))<div class="text-xs text-slate-500">{{ \App\Support\LocalizedText::display('بدون شروط: كل المستفيدين') }}</div>@endif
        </div>
    @empty <p class="text-sm text-slate-500">{{ \App\Support\LocalizedText::display('لا توجد بنود بعد.') }}</p> @endforelse

    @if ($stockPlans->isNotEmpty() || $reservedStock->isNotEmpty() || $distributedStock->isNotEmpty())
        <div class="mt-3 overflow-x-auto">
            <table class="w-full text-sm">
                <caption class="mb-1 text-start font-medium">{{ __('حركة أصناف الحملة') }}</caption>
                <thead><tr><th class="text-start">{{ __('الصنف') }}</th><th class="text-start">{{ __('الكمية المخططة') }}</th><th class="text-start">{{ __('الكمية المحجوزة حاليًا') }}</th><th class="text-start">{{ __('الكمية المسلّمة فعليًا') }}</th></tr></thead>
                <tbody>
                @foreach ($stockTotals as $stock)
                    <tr class="border-t"><td class="p-1">{{ app()->isLocale('en') ? ($stock->name_en ?: $stock->name) : $stock->name }} · {{ $stock->unit }}</td>
                        <td><bdi>{{ \App\Support\Labels::qty($stock->planned) }}</bdi></td>
                        <td><bdi>{{ \App\Support\Labels::qty($reservedStock[$stock->id] ?? 0) }}</bdi></td>
                        <td><bdi>{{ \App\Support\Labels::qty($distributedStock[$stock->id] ?? 0) }}</bdi></td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
    @if (in_array($c->status, ['draft', 'preparing']))
    <form method="POST" action="{{ route('admin.campaigns.items', $c) }}" class="mt-3 space-y-2 border-t pt-3">
        @csrf
        <div class="grid gap-2 sm:grid-cols-4">
            <select name="aid_type_id" class="rounded border border-slate-300 bg-white p-2">@foreach ($aidTypes as $t)<option value="{{ $t->id }}">{{ $t->displayName() }} ({{ $t->unit }})</option>@endforeach</select>
            <select name="mode" class="rounded border border-slate-300 bg-white p-2"><option value="household">{{ \App\Support\LocalizedText::display('للأسرة') }}</option><option value="individual">{{ \App\Support\LocalizedText::display('للفرد') }}</option></select>
            <input name="base_quantity" type="number" step="0.01" min="0" placeholder="{{ \App\Support\LocalizedText::display('الكمية الأساسية') }}" class="rounded border border-slate-300 p-2">
            <input name="per_member_quantity" type="number" step="0.01" min="0" placeholder="{{ \App\Support\LocalizedText::display('لكل فرد إضافي') }}" class="rounded border border-slate-300 p-2">
        </div>
        @include('admin.campaigns.eligibility-fields')
        @include('admin.campaigns.stock-plan-fields')
        <button class="btn btn-primary">{{ \App\Support\LocalizedText::display('حفظ البند') }}</button>
    </form>
    <a class="btn btn-light mt-3" href="{{ route('admin.aid-types.index') }}">{{ __('إدارة أنواع المساعدة') }}</a>
    @endif
</div>

<div class="card">
    <h2 class="mb-2 font-bold">{{ \App\Support\LocalizedText::display('الاستحقاقات والتوزيع على المراكز') }}</h2>
    <p class="text-sm">{{ \App\Support\LocalizedText::display('عدد الاستحقاقات') }}: <b>{{ $entitlementCount }}</b></p>
    @if ($byStatus->isNotEmpty())<div class="mt-1 flex flex-wrap gap-1">@foreach ($byStatus as $s => $n)<span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs">{{ \App\Support\Labels::get(\App\Support\Labels::ENTITLEMENT, $s) }}: {{ $n }}</span>@endforeach</div>@endif
    <p class="mt-2 text-sm">{{ \App\Support\LocalizedText::display('تم توزيع') }} <b>{{ $assigned }}</b> {{ \App\Support\LocalizedText::display('من') }} <b>{{ $entitlementCount }}</b> {{ \App\Support\LocalizedText::display('استحقاق على المراكز') }}@if ($entitlementCount > $assigned) <span class="text-amber-800">({{ \App\Support\LocalizedText::display('الباقي بلا مركز') }})</span>@endif</p>
    @if ($perCenter->isNotEmpty())<ul class="mt-1 list-disc ps-5 text-sm">@foreach ($perCenter as $cid => $n)<li>{{ $centers[$cid]->name ?? \App\Support\LocalizedText::display('مركز محذوف') }}: {{ $n }}</li>@endforeach</ul>@endif
    <div class="mt-3 flex flex-wrap gap-2">
        @if ($c->status === 'preparing')
            <form method="POST" action="{{ route('admin.campaigns.entitlements', $c) }}">@csrf<button class="rounded bg-slate-800 px-3 py-2 text-white">{{ \App\Support\LocalizedText::display('توليد الاستحقاقات') }}</button></form>
            <form method="POST" action="{{ route('admin.campaigns.assignments.generate', $c) }}">@csrf<button class="rounded bg-slate-800 px-3 py-2 text-white">{{ \App\Support\LocalizedText::display('توزيع على المراكز حسب العنوان') }}</button></form>
        @endif
        <a href="{{ route('admin.campaigns.assignments', $c) }}" class="btn btn-primary">{{ \App\Support\LocalizedText::display('قوائم التوزيع') }}</a>
        @if (app(\App\Modules\Access\Services\AccessService::class)->isOrganizationAdmin(auth()->user(), $c->organization_id))
            <a href="{{ route('admin.campaigns.receipts', $c) }}" class="btn btn-light">{{ \App\Support\LocalizedText::display('إيصالات التسليم') }}</a>
        @endif
    </div>
    @if ($c->status === 'preparing' && app(\App\Modules\Access\Services\AccessService::class)->can(auth()->user(), $c->organization_id, 'campaigns.manage'))
        <div class="mt-3">@include('admin.campaigns.schedule')</div>
    @endif
    @if (in_array($c->status, ['preparing','approved','active']) && app(\App\Modules\Access\Services\AccessService::class)->can(auth()->user(), $c->organization_id, 'campaigns.manage')
        && ($c->status === 'preparing' || app(\App\Modules\Access\Services\AccessService::class)->can(auth()->user(), $c->organization_id, 'assignments.reassign_after_approval')))
        <form method="POST" action="{{ route('admin.campaigns.assignments.generate', $c) }}" class="mt-4 flex flex-wrap items-end gap-2">
            @csrf
            @include('admin.campaigns.early-delivery')
            <button class="btn btn-light">{{ __('حفظ السياسة') }}</button>
        </form>
    @endif
</div>
</div>
@endsection
