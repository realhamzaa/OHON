@extends('layouts.app')
@section('title', 'مستفيدو المركز')
@section('width', 'max-w-5xl')
@section('content')
<h1 class="mb-1 text-xl font-bold">مستفيدو {{ $center->name }}</h1>
<form method="GET" class="mb-3 flex gap-2">
    <input name="q" value="{{ $term }}" placeholder="بحث بالاسم أو رقم الهوية" class="w-full rounded border border-slate-300 p-2">
    <button class="btn btn-primary">بحث</button>
    <a class="btn" href="{{ route('center.beneficiaries', array_filter(['q' => $term, 'format' => 'csv'])) }}">CSV</a>
</form>
<div class="overflow-x-auto card !p-0"><table class="w-full text-right text-sm">
    <thead class="bg-slate-50"><tr><th class="p-2">الاسم</th><th class="p-2">رقم الهوية</th><th class="p-2">الحملة</th><th class="p-2">الحالة</th></tr></thead>
    <tbody>
    @forelse ($rows as $x)
        <tr class="border-t"><td class="p-2">{{ $x->name }}</td><td class="p-2" dir="ltr">{{ $x->nid }}</td><td class="p-2">{{ $x->campaign }}</td><td class="p-2">{{ \App\Support\Labels::get(\App\Support\Labels::ENTITLEMENT, $x->status) }}</td></tr>
    @empty
        <tr><td colspan="4" class="empty p-4">لا يوجد مستفيدون موزّعون على هذا المركز.</td></tr>
    @endforelse
    </tbody>
</table></div>
<div class="mt-3">{{ $rows->links() }}</div>
@endsection
