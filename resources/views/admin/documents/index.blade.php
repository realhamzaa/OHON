@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('الوثائق الرسمية'))
@section('width', 'max-w-5xl')
@section('content')
<x-page-heading :title="\App\Support\LocalizedText::display('الوثائق الرسمية')" />
<form method="GET" class="card filter-bar">
    <select name="type" aria-label="{{ __('النوع') }}"><option value="">{{ __('كل الأنواع') }}</option>@foreach (config('ohon.documents.types') as $k => $n)<option value="{{ $k }}" @selected(request('type') === $k)>{{ __($n) }}</option>@endforeach</select>
    <select name="status"><option value="">{{ \App\Support\LocalizedText::display('كل الحالات') }}</option>@foreach (['issued' => \App\Support\LocalizedText::display('صادرة'), 'cancelled' => \App\Support\LocalizedText::display('ملغاة'), 'replaced' => \App\Support\LocalizedText::display('مستبدلة')] as $k => $n)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $n }}</option>@endforeach</select>
    <button class="btn btn-dark btn-sm">{{ \App\Support\LocalizedText::display('تطبيق') }}</button>
</form>
<div class="data-panel mb-3">
<table class="w-full text-sm"><thead class="bg-slate-100"><tr><th class="p-2 text-start">{{ \App\Support\LocalizedText::display('الرقم') }}</th><th class="p-2 text-start">{{ \App\Support\LocalizedText::display('العنوان') }}</th><th class="p-2 text-start">{{ \App\Support\LocalizedText::display('التاريخ') }}</th><th class="p-2 text-start">{{ \App\Support\LocalizedText::display('الحالة') }}</th></tr></thead><tbody>
@forelse ($docs as $d)
<tr class="border-t"><td class="p-2" dir="ltr"><a class="underline" href="{{ route('admin.documents.show', $d->id) }}">{{ $d->number }}</a></td><td class="p-2">{{ $d->title }}</td><td class="p-2" dir="ltr">{{ substr((string) $d->issued_at, 0, 10) }}</td>
<td class="p-2">{{ ['issued' => \App\Support\LocalizedText::display('صادرة'), 'cancelled' => \App\Support\LocalizedText::display('ملغاة'), 'replaced' => \App\Support\LocalizedText::display('مستبدلة')][$d->status] }}</td></tr>
@empty<tr><td colspan="4" class="p-3 text-slate-500">{{ \App\Support\LocalizedText::display('لا توجد وثائق بعد.') }}</td></tr>@endforelse
</tbody></table></div>
{{ $docs->links() }}

<div class="module-grid mt-4">
    <div class="card">
        <h2 class="mb-2 font-bold">{{ \App\Support\LocalizedText::display('إصدار وثيقة من تقرير') }}</h2>
        <form method="POST" action="{{ route('admin.documents.report') }}" class="flex gap-2">@csrf
            <select name="key" aria-label="{{ __('التقرير') }}" class="min-w-0 flex-1">@foreach ($reports as $k => $m)<option value="{{ $k }}">{{ \App\Support\LocalizedText::display($m['title']) }}</option>@endforeach</select>
            <button class="btn btn-primary btn-sm">{{ \App\Support\LocalizedText::display('إصدار') }}</button></form>
        <p class="mt-1 text-xs text-slate-500">{{ \App\Support\LocalizedText::display('للتقارير ذات الفلاتر افتح التقرير نفسه واضغط') }} «{{ \App\Support\LocalizedText::display('إصدار وثيقة رسمية') }}».</p>
    </div>
    <div class="card">
        <h2 class="mb-2 font-bold">{{ \App\Support\LocalizedText::display('إصدار وثيقة حدث / محضر') }}</h2>
        <form method="POST" action="{{ route('admin.documents.event') }}" class="space-y-2">@csrf
            <input name="title" placeholder="{{ \App\Support\LocalizedText::display('العنوان') }}" class="w-full" required>
            <textarea name="body" rows="3" placeholder="{{ \App\Support\LocalizedText::display('النص') }}" class="w-full" required></textarea>
            <button class="btn btn-primary btn-sm">{{ \App\Support\LocalizedText::display('إصدار') }}</button></form>
    </div>
</div>
<div class="card mt-4">
    <h2 class="mb-2 font-bold">{{ \App\Support\LocalizedText::display('إيصال تسليم (آخر العمليات') }})</h2>
    @forelse ($receipts as $x)
        <form method="POST" action="{{ route('admin.documents.delivery', $x->id) }}" class="flex items-center justify-between border-t py-1 text-sm">@csrf
            <span>{{ $x->recipient_name }} · {{ $x->campaign }} · <span dir="ltr">{{ substr((string) $x->created_at, 0, 16) }}</span></span><button class="btn btn-light btn-sm">{{ \App\Support\LocalizedText::display('إصدار إيصال') }}</button></form>
    @empty<p class="text-sm text-slate-500">{{ \App\Support\LocalizedText::display('لا توجد عمليات تسليم.') }}</p>@endforelse
</div>
@endsection
