@extends('layouts.app')
@section('title', 'المراكز والمناطق')
@section('width', 'max-w-5xl')
@section('content')
<div class="grid gap-6 md:grid-cols-2">
<section class="space-y-3">
    <h1 class="text-xl font-bold">المراكز</h1>
    <form method="POST" action="{{ route('admin.geo.centers.store') }}" class="space-y-2 rounded-lg bg-white p-4 shadow">
        @csrf
        <x-field name="name" label="اسم المركز" required /><x-field name="code" label="رمز المركز" dir="ltr" required />
        <x-field name="phone" label="الهاتف" dir="ltr" /><x-field name="address" label="العنوان" />
        <button class="rounded bg-emerald-700 px-4 py-2 text-white">إضافة مركز</button>
    </form>
    @foreach ($centers as $c)
        <div class="flex items-center justify-between rounded-lg bg-white p-3 shadow">
            <div><b>{{ $c->name }}</b> <span class="text-sm text-slate-500" dir="ltr">{{ $c->code }}</span>
                @unless ($c->is_active)<span class="rounded bg-slate-200 px-2 text-sm">معطّل</span>@endunless</div>
            <form method="POST" action="{{ route('admin.geo.centers.toggle', $c) }}">@csrf<button class="rounded bg-slate-200 px-2 py-1 text-sm">{{ $c->is_active ? 'تعطيل' : 'تفعيل' }}</button></form>
        </div>
    @endforeach
</section>
<section class="space-y-3">
    <h2 class="text-xl font-bold">المناطق</h2>
    <form method="POST" action="{{ route('admin.geo.areas.store') }}" class="space-y-2 rounded-lg bg-white p-4 shadow">
        @csrf
        <label class="block text-sm font-medium">المستوى</label>
        <select name="level" class="w-full rounded border border-slate-300 bg-white p-2">@foreach ($levels as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
        <x-field name="custom_level" label="اسم المستوى (إذا اخترت مستوى آخر)" />
        <x-field name="name" label="اسم المنطقة" required /><x-field name="code" label="رمز المنطقة" dir="ltr" required />
        <label class="block text-sm font-medium">المنطقة الأم</label>
        <select name="parent_id" class="w-full rounded border border-slate-300 bg-white p-2"><option value="">-- بدون --</option>@foreach ($areas as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select>
        <button class="rounded bg-emerald-700 px-4 py-2 text-white">إضافة منطقة</button>
    </form>
    @foreach ($areas as $a)
        <div class="rounded-lg bg-white p-3 shadow">
            <div><b>{{ $a->name }}</b> <span class="text-sm text-slate-500">{{ $levels[$a->level] ?? $a->level }}{{ $a->parent ? ' - تابعة لـ '.$a->parent->name : '' }}</span></div>
            <div class="my-1 text-sm">المراكز: @forelse ($a->centers as $c){{ $c->name }}{{ $c->pivot->is_default ? ' (افتراضي)' : '' }}@if (! $loop->last)، @endif @empty - @endforelse</div>
            <form method="POST" action="{{ route('admin.geo.areas.centers', $a) }}" class="flex flex-wrap items-center gap-2">
                @csrf
                <select name="center_id" class="rounded border border-slate-300 bg-white p-1 text-sm">@foreach ($centers as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select>
                <label class="text-sm"><input type="checkbox" name="is_default" value="1"> افتراضي</label>
                <button class="rounded bg-slate-200 px-2 py-1 text-sm">ربط</button>
            </form>
        </div>
    @endforeach
</section>
</div>
@endsection
