@extends('layouts.app')
@section('title', 'المستفيدون')
@section('width', 'max-w-5xl')
@section('content')
<div class="mb-4 flex flex-wrap items-center justify-between gap-2">
    <h1 class="text-xl font-bold">المستفيدون</h1>
    <a href="{{ route('admin.beneficiaries.create') }}" class="rounded bg-emerald-700 px-4 py-2 text-white">إضافة مستفيد</a>
</div>
<form method="GET" class="mb-4 flex gap-2">
    <input name="q" value="{{ $q }}" placeholder="بحث بالاسم أو رقم الهوية أو الرقم الداخلي" class="min-w-0 flex-1 rounded border border-slate-300 p-2">
    <button class="rounded bg-slate-800 px-4 text-white">بحث</button>
</form>
<div class="overflow-x-auto rounded-lg bg-white shadow">
<table class="w-full text-right text-sm">
    <thead class="bg-slate-50"><tr><th class="p-2">الرقم</th><th class="p-2">الاسم</th><th class="p-2">رقم الهوية</th><th class="p-2">الهاتف</th><th class="p-2">الحالة</th></tr></thead>
    <tbody>
    @forelse ($list as $b)
        <tr class="border-t"><td class="p-2">{{ $b->beneficiary_number }}</td>
            <td class="p-2"><a class="text-emerald-800 underline" href="{{ route('admin.beneficiaries.show', $b) }}">{{ $b->full_name }}</a></td>
            <td class="p-2" dir="ltr">{{ $b->national_id }}</td><td class="p-2" dir="ltr">{{ $b->phone }}</td>
            <td class="p-2">{{ $b->is_active ? 'فعّال' : 'غير فعّال' }}</td></tr>
    @empty
        <tr><td colspan="5" class="p-4 text-center text-slate-500">لا يوجد مستفيدون.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
<div class="mt-4">{{ $list->links() }}</div>
@endsection
