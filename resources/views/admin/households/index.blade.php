@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('الأسر'))
@section('width', 'max-w-4xl')
@section('content')
<header class="registry-intro flex flex-wrap items-center justify-between gap-3">
    <div><h1>{{ \App\Support\LocalizedText::display('سجلّ الأسر') }}</h1><p>{{ \App\Support\LocalizedText::display('ابحث عن أسرة لعرض أفرادها وعناوينها واستحقاقاتها.') }}</p></div>
    @if ($canManage)<a href="{{ route('admin.beneficiaries.index') }}" class="btn btn-primary">{{ \App\Support\LocalizedText::display('اختر مستفيدًا لإدارة أسرته') }}</a>@endif
</header>
<form method="GET" class="mb-4 flex gap-2">
    <input name="q" value="{{ $q }}" placeholder="{{ \App\Support\LocalizedText::display('بحث باسم الأسرة أو ربها') }}" class="min-w-0 flex-1 rounded border border-slate-300 p-2">
    <button class="rounded bg-slate-800 px-4 text-white">{{ \App\Support\LocalizedText::display('بحث') }}</button>
</form>
<div class="data-panel"><table class="w-full text-start text-sm">
    <thead class="bg-slate-50"><tr><th class="p-2">{{ \App\Support\LocalizedText::display('الأسرة') }}</th><th class="p-2">{{ \App\Support\LocalizedText::display('عدد الأفراد') }}</th></tr></thead>
    <tbody>@forelse ($list as $h)
        <tr class="border-t"><td class="p-2"><a class="text-emerald-800 underline" href="{{ route('admin.households.show', $h) }}">{{ $h->name ?: ($h->headMembership?->beneficiary?->displayName() ?: $h->code) }}</a></td><td class="p-2">{{ $h->current_members_count + $h->current_residents_count }}</td></tr>
    @empty <tr><td colspan="2" class="p-4 text-center text-slate-500">{{ \App\Support\LocalizedText::display('لا توجد أسر.') }}</td></tr> @endforelse</tbody></table></div>
<div class="mt-4">{{ $list->links() }}</div>
@endsection
