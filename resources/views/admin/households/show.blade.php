@extends('layouts.app')
@section('title', 'أسرة '.$h->code)
@section('width', 'max-w-4xl')
@section('content')
<div class="space-y-4">
<h1 class="text-xl font-bold">الأسرة {{ $h->code }}</h1>

<div class="rounded-lg bg-white p-4 shadow">
    <h2 class="mb-2 font-bold">الأعضاء الحاليون ({{ $members->count() }})</h2>
    @forelse ($members as $m)
        <div class="flex flex-wrap items-center justify-between gap-2 border-t py-2">
            <div><a class="text-emerald-800 underline" href="{{ route('admin.beneficiaries.show', $m->beneficiary) }}">{{ $m->beneficiary->full_name }}</a>
                <span class="text-sm text-slate-500" dir="ltr">{{ $m->beneficiary->national_id }}</span>
                @if ($m->is_head)<span class="rounded bg-amber-100 px-2 text-sm">رب الأسرة</span>@endif
                @if ($m->relationship)<span class="text-sm text-slate-500">({{ $m->relationship }})</span>@endif</div>
            <div class="flex gap-2">
                @if (! $m->is_head)
                <form method="POST" action="{{ route('admin.households.head', [$h, $m->beneficiary]) }}">@csrf<button class="rounded bg-slate-200 px-2 py-1 text-sm">تعيين كرب أسرة</button></form>
                @endif
                <form method="POST" action="{{ route('admin.households.members.remove', [$h, $m->beneficiary]) }}" onsubmit="return confirm('إزالة العضو من الأسرة؟')">@csrf @method('DELETE')<button class="rounded bg-red-100 px-2 py-1 text-sm text-red-800">إزالة</button></form>
            </div>
        </div>
    @empty <p class="text-sm text-slate-500">لا أعضاء.</p> @endforelse
</div>

<form method="POST" action="{{ route('admin.households.members.add', $h) }}" class="space-y-2 rounded-lg bg-white p-4 shadow">
    @csrf
    <h2 class="font-bold">إضافة عضو (أو نقله من أسرة أخرى)</h2>
    <div class="grid gap-2 sm:grid-cols-2">
        <x-field name="national_id" label="رقم هوية المستفيد" dir="ltr" required />
        <x-field name="relationship" label="صلة القرابة" />
    </div>
    <label class="flex items-center gap-2"><input type="checkbox" name="head" value="1"> رب الأسرة</label>
    <p class="text-sm text-slate-600">إذا كان المستفيد في أسرة أخرى سيتم نقله وسجل العضوية السابق يبقى محفوظاً.</p>
    <button class="rounded bg-emerald-700 px-4 py-2 text-white">إضافة / نقل</button>
</form>

<div class="rounded-lg bg-white p-4 shadow">
    <h2 class="mb-2 font-bold">العنوان</h2>
    <form method="POST" action="{{ route('admin.households.address', $h) }}" class="grid gap-2 sm:grid-cols-3">
        @csrf
        <select name="area_id" class="rounded border border-slate-300 bg-white p-2">
            <option value="">-- المنطقة --</option>
            @foreach ($areas as $a)<option value="{{ $a->id }}">{{ $a->name }} ({{ $a->level }})</option>@endforeach
        </select>
        <input name="address_line" placeholder="العنوان التفصيلي" class="rounded border border-slate-300 p-2">
        <button class="rounded bg-slate-800 px-4 py-2 text-white">تغيير العنوان</button>
    </form>
    <h3 class="mt-4 text-sm font-bold">سجل العناوين</h3>
    @foreach ($addresses as $a)
        <div class="border-t py-1 text-sm">{{ $a->area?->name }} {{ $a->address_line }}
            <span class="text-slate-500" dir="ltr">{{ $a->valid_from->format('Y-m-d') }} → {{ $a->valid_to?->format('Y-m-d') ?? 'الآن' }}</span></div>
    @endforeach
</div>

<div class="rounded-lg bg-white p-4 shadow">
    <h2 class="mb-2 font-bold">الأعضاء السابقون</h2>
    @forelse ($past as $m)
        <div class="border-t py-1 text-sm">{{ $m->beneficiary->full_name }} <span class="text-slate-500" dir="ltr">{{ $m->joined_at->format('Y-m-d') }} → {{ $m->left_at->format('Y-m-d') }}</span></div>
    @empty <p class="text-sm text-slate-500">لا يوجد.</p> @endforelse
</div>
</div>
@endsection
