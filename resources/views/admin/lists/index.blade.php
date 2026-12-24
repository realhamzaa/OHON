@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('القوائم المحفوظة'))
@section('content')
<p class="mb-3 text-sm">{{ __('القوائم تحفظ مجموعات محددة من المستفيدين، ويمكن استيرادها وإصدار نسخ معتمدة منها للوثائق.') }}</p>
<x-page-heading :title="\App\Support\LocalizedText::display('القوائم المحفوظة')" />
<x-action-drawer :label="__('إنشاء قائمة')" :open="$errors->any()" class="mb-4">
<form method="POST" action="{{ route('admin.lists.store') }}" class="space-y-3">@csrf
    <x-field name="name" label="{{ \App\Support\LocalizedText::display('اسم القائمة') }}" required /><x-field name="source" label="{{ \App\Support\LocalizedText::display('المصدر') }}" />
    <button class="btn btn-primary">{{ \App\Support\LocalizedText::display('إنشاء') }}</button>
    <p class="text-sm text-slate-500">{{ \App\Support\LocalizedText::display('لإضافة مستفيدين: استورد ملف أرقام هوية من') }} «{{ \App\Support\LocalizedText::display('الاستيراد') }}» {{ \App\Support\LocalizedText::display('بنوع قائمة.') }}</p></form>
</x-action-drawer>
@forelse ($lists as $l)
    <div class="mb-2 card !p-3"><b>{{ $l->name }}</b> <span class="text-sm text-slate-500">{{ $l->source }}</span>
        <div class="mt-1 flex flex-wrap gap-2">
        @foreach ($versions[$l->id] ?? [] as $v)
            <a class="rounded bg-slate-100 px-2 py-1 text-sm" href="{{ route('admin.lists.show', $v->id) }}">{{ \App\Support\LocalizedText::display('نسخة') }} {{ $v->version_no }} · {{ ['draft' => \App\Support\LocalizedText::display('مسودة'), 'pending' => \App\Support\LocalizedText::display('بانتظار الموافقة'), 'approved' => \App\Support\LocalizedText::display('معتمدة')][$v->status] }}</a>
        @endforeach
        </div></div>
@empty
    <p class="empty">{{ \App\Support\LocalizedText::display('لا توجد قوائم.') }}</p>
@endforelse
@endsection
