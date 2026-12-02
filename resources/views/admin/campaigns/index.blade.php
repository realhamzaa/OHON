@extends('layouts.app')
@section('title', 'الحملات')
@section('width', 'max-w-4xl')
@section('content')
<h1 class="mb-4 text-xl font-bold">الحملات</h1>
<form method="POST" action="{{ route('admin.campaigns.store') }}" class="mb-4 grid gap-2 rounded-lg bg-white p-4 shadow sm:grid-cols-3">
    @csrf
    <input name="name" placeholder="اسم الحملة" value="{{ old('name') }}" class="rounded border border-slate-300 p-2">
    <input name="code" placeholder="الرمز" dir="ltr" value="{{ old('code') }}" class="rounded border border-slate-300 p-2">
    <button class="rounded bg-emerald-700 px-4 py-2 text-white">إنشاء حملة</button>
</form>
@forelse ($list as $c)
    <a href="{{ route('admin.campaigns.show', $c) }}" class="mb-2 flex items-center justify-between rounded-lg bg-white p-4 shadow">
        <span class="font-semibold">{{ $c->name }} <span class="text-sm text-slate-500" dir="ltr">{{ $c->code }}</span></span>
        <span class="rounded bg-slate-100 px-2 py-1 text-sm">{{ $statusAr[$c->status] }}</span>
    </a>
@empty <p class="rounded bg-white p-4 shadow">لا توجد حملات.</p> @endforelse
@endsection
