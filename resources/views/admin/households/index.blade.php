@extends('layouts.app')
@section('title', 'الأسر')
@section('width', 'max-w-4xl')
@section('content')
<h1 class="mb-4 text-xl font-bold">الأسر</h1>
<form method="POST" action="{{ route('admin.households.store') }}" class="mb-4 flex gap-2 rounded-lg bg-white p-4 shadow">
    @csrf
    <input name="code" placeholder="رمز الأسرة الجديدة" class="min-w-0 flex-1 rounded border border-slate-300 p-2" value="{{ old('code') }}">
    <button class="rounded bg-emerald-700 px-4 text-white">إضافة أسرة</button>
</form>
<form method="GET" class="mb-4 flex gap-2">
    <input name="q" value="{{ $q }}" placeholder="بحث برمز الأسرة" class="min-w-0 flex-1 rounded border border-slate-300 p-2">
    <button class="rounded bg-slate-800 px-4 text-white">بحث</button>
</form>
<div class="overflow-x-auto rounded-lg bg-white shadow"><table class="w-full text-right text-sm">
    <thead class="bg-slate-50"><tr><th class="p-2">الرمز</th><th class="p-2">عدد الأفراد</th></tr></thead>
    <tbody>@forelse ($list as $h)
        <tr class="border-t"><td class="p-2"><a class="text-emerald-800 underline" href="{{ route('admin.households.show', $h) }}">{{ $h->code }}</a></td><td class="p-2">{{ $h->current_members_count }}</td></tr>
    @empty <tr><td colspan="2" class="p-4 text-center text-slate-500">لا توجد أسر.</td></tr> @endforelse</tbody></table></div>
<div class="mt-4">{{ $list->links() }}</div>
@endsection
