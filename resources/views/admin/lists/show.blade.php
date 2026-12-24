@extends('layouts.app')
@section('title', $list->name)
@section('content')
<x-back-link :href="route('admin.lists.index')" class="mb-2" />
<x-page-heading :title="$list->name" :description="__('نسخة').' '.$v->version_no" />
<p class="mb-3 text-sm text-slate-600">{{ ['draft' => \App\Support\LocalizedText::display('مسودة (قابلة للتعديل)'), 'pending' => \App\Support\LocalizedText::display('بانتظار الموافقة'), 'approved' => \App\Support\LocalizedText::display('معتمدة (لا تتغير)')][$v->status] }} · {{ $v->original_file_name }}</p>
<div class="mb-3 flex flex-wrap gap-2">
    @if ($v->status === 'draft')<form method="POST" action="{{ route('admin.lists.submit', $v->id) }}">@csrf<button class="btn btn-primary btn-sm">{{ \App\Support\LocalizedText::display('إرسال للموافقة') }}</button></form>@endif
    @if ($canDoc ?? false)<form method="POST" action="{{ route('admin.documents.list', $v->id) }}" data-confirm="{{ __('إصدار وثيقة رسمية لهذه النسخة؟') }}">@csrf<button class="btn btn-light btn-sm">{{ \App\Support\LocalizedText::display('إصدار وثيقة رسمية') }}</button></form>@endif
    <form method="POST" action="{{ route('admin.lists.new', $v->id) }}">@csrf<button class="btn btn-dark btn-sm">{{ \App\Support\LocalizedText::display('نسخة جديدة للتعديل') }}</button></form>
    @foreach ($others as $o)<a class="btn btn-light btn-sm" href="{{ route('admin.lists.show', $v->id) }}?with={{ $o->id }}">{{ \App\Support\LocalizedText::display('قارن مع نسخة') }} {{ $o->version_no }}</a>@endforeach
</div>
@if ($compare)
<div class="mb-4 rounded bg-white p-3 shadow"><b>{{ \App\Support\LocalizedText::display('المقارنة') }}</b> ({{ \App\Support\LocalizedText::display('المقارَن') }} ← {{ \App\Support\LocalizedText::display('الحالية): مشترك') }} {{ $compare['same'] }}
    <div>{{ \App\Support\LocalizedText::display('أُضيف') }}: @forelse ($compare['added'] as $m){{ $m->full_name }} ({{ $m->national_id }}){{ \App\Support\LocalizedText::display('،') }} @empty {{ \App\Support\LocalizedText::display('لا شيء') }} @endforelse</div>
    <div>{{ \App\Support\LocalizedText::display('أُزيل') }}: @forelse ($compare['removed'] as $m){{ $m->full_name }} ({{ $m->national_id }}){{ \App\Support\LocalizedText::display('،') }} @empty {{ \App\Support\LocalizedText::display('لا شيء') }} @endforelse</div></div>
@endif
@if ($v->status === 'draft')
<form method="POST" action="{{ route('admin.lists.members.add', $v->id) }}" class="mb-3 flex gap-2">@csrf<input name="national_id" placeholder="{{ \App\Support\LocalizedText::display('رقم الهوية') }}" dir="ltr" class="rounded border p-2"><button class="btn btn-primary">{{ \App\Support\LocalizedText::display('إضافة') }}</button></form>
@endif
@foreach ($members as $m)
<div class="mb-1 flex items-center justify-between rounded bg-white p-2 shadow"><span>{{ $m->full_name }} <span class="text-sm text-slate-500" dir="ltr">{{ $m->national_id }}</span></span>
    @if ($v->status === 'draft')<form method="POST" action="{{ route('admin.lists.members.remove', [$v->id, $m->id]) }}">@csrf @method('DELETE')<button class="text-sm text-red-700">{{ \App\Support\LocalizedText::display('إزالة') }}</button></form>@endif</div>
@endforeach
@endsection
