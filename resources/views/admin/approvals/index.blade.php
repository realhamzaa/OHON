@extends('layouts.app')
@section('title', 'الموافقات')
@section('width', 'max-w-4xl')
@section('content')
<h1 class="mb-3 text-xl font-bold">الموافقات</h1>
@forelse ($rows as $r)
    @php($p = json_decode((string) $r->payload, true) ?: [])
    <div class="mb-3 card">
        <div class="flex items-center justify-between"><b>{{ $types[$r->type] ?? $r->type }}</b>
            <span class="rounded px-2 text-sm {{ $r->status === 'pending' ? 'bg-amber-100' : ($r->status === 'approved' ? 'bg-emerald-100' : 'bg-red-100') }}">{{ ['pending' => 'بانتظار القرار', 'approved' => 'موافق عليه', 'rejected' => 'مرفوض'][$r->status] }}</span></div>
        <p class="text-sm text-slate-600">{{ $r->reason }} @if (isset($p['delta']))· التعديل: {{ $p['delta'] }}@endif</p>
        <div class="text-xs text-slate-500">{{ substr((string) $r->created_at, 0, 16) }} · الخطوة {{ $r->current_step }}</div>
        @foreach ($decisions[$r->id] ?? [] as $d)<div class="text-xs">خطوة {{ $d->step_no }}: {{ $d->decision === 'approve' ? 'موافقة' : 'رفض' }} {{ $d->reason }}</div>@endforeach
        @if ($svc->canDecide($org, $r, auth()->user()))
            <form method="POST" action="{{ route('admin.approvals.decide', $r->id) }}" class="mt-2 flex flex-wrap gap-2">@csrf
                <input name="reason" placeholder="السبب (مطلوب عند الرفض)" class="rounded border p-1">
                <button name="decision" value="approve" class="btn btn-primary btn-sm">موافقة</button>
                <button name="decision" value="reject" class="btn btn-danger btn-sm">رفض</button></form>
        @endif
    </div>
@empty
    <p class="empty">لا توجد طلبات.</p>
@endforelse

@if ($canConfigure)
<h2 class="mt-6 mb-2 font-bold">إعداد خطوات الموافقة</h2>
<p class="mb-3 text-sm text-slate-600">لكل نوع حتى 3 خطوات، وكل خطوة تتطلب صلاحية معيّنة بالترتيب. اتركها فارغة للوضع الافتراضي (خطوة واحدة: «اتخاذ قرار الموافقة»).</p>
@foreach ($types as $t => $label)
<form method="POST" action="{{ route('admin.approvals.flows') }}" class="mb-3 card">@csrf<input type="hidden" name="type" value="{{ $t }}">
    <div class="mb-3 font-bold">{{ $label }}</div>
    <div class="grid gap-3 md:grid-cols-3">
    @for ($i = 0; $i < 3; $i++)
        <div>
            <label class="mb-1 block text-xs text-slate-500">الخطوة {{ $i + 1 }}</label>
            <select name="steps[]" class="w-full"><option value="">— بدون —</option>@foreach ($permissions as $perm)<option value="{{ $perm }}" @selected(($flows[$t][$i] ?? null) === $perm)>{{ \App\Modules\Access\Services\PermissionCatalog::label($perm) }}</option>@endforeach</select>
        </div>
    @endfor
    </div>
    <div class="mt-3 text-left"><button class="btn btn-dark btn-sm">حفظ</button></div></form>
@endforeach
@endif
@endsection
