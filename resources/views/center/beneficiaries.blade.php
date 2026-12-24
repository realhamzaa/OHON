@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('مستفيدو المركز'))
@section('width', 'max-w-5xl')
@section('content')
<x-page-heading :title="__('مستفيدو المركز')" :description="$center->name" />
<div class="mb-3 flex flex-wrap gap-2">
    <form method="GET" class="flex flex-1 gap-2">
        <input name="q" value="{{ $term }}" placeholder="{{ \App\Support\LocalizedText::display('بحث بالاسم أو رقم الهوية') }}" class="w-full rounded border border-slate-300 p-2">
        <button class="btn btn-primary">{{ \App\Support\LocalizedText::display('بحث') }}</button>
    </form>
    <form method="POST" action="{{ route('center.exports.create', 'beneficiaries') }}">@csrf<input type="hidden" name="q" value="{{ $term }}"><button class="btn btn-light btn-sm">{{ __('تجهيز الملف') }} CSV</button></form>
</div>
<div class="data-panel"><table class="w-full text-start text-sm">
    <thead class="bg-slate-50"><tr><th class="p-2">{{ \App\Support\LocalizedText::display('الاسم') }}</th><th class="p-2">{{ \App\Support\LocalizedText::display('رقم الهوية') }}</th><th class="p-2">{{ \App\Support\LocalizedText::display('الحملة') }}</th><th class="p-2">{{ \App\Support\LocalizedText::display('الحالة') }}</th><th class="p-2">{{ __('يوم التوزيع') }}</th></tr></thead>
    <tbody>
    @forelse ($rows as $x)
        <tr class="border-t"><td class="p-2"><bdi>{{ app()->isLocale('en') ? ($x->full_name_en ?? $x->full_name_ar ?? $x->name) : ($x->full_name_ar ?? $x->full_name_en ?? $x->name) }}</bdi></td><td class="p-2" dir="ltr">{{ $x->nid }}</td><td class="p-2">{{ $x->campaign }}</td><td class="p-2">{{ \App\Support\Labels::get(\App\Support\Labels::ENTITLEMENT, $x->status) }}</td><td class="p-2"><bdi>{{ $x->scheduled_on ?? __('بلا موعد') }}</bdi></td></tr>
    @empty
        <tr><td colspan="5" class="empty p-4">{{ \App\Support\LocalizedText::display('لا يوجد مستفيدون موزّعون على هذا المركز.') }}</td></tr>
    @endforelse
    </tbody>
</table></div>
<div class="mt-3">{{ $rows->links() }}</div>
@endsection
