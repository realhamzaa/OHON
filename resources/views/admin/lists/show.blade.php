@extends('layouts.app')
@section('title', $list->name)
@section('content')
<h1 class="text-xl font-bold">{{ $list->name }} · نسخة {{ $v->version_no }}</h1>
<p class="mb-3 text-sm text-slate-600">{{ ['draft' => 'مسودة (قابلة للتعديل)', 'pending' => 'بانتظار الموافقة', 'approved' => 'معتمدة (لا تتغير)'][$v->status] }} · {{ $v->original_file_name }}</p>
<div class="mb-3 flex flex-wrap gap-2">
    @if ($v->status === 'draft')<form method="POST" action="{{ route('admin.lists.submit', $v->id) }}">@csrf<button class="btn btn-primary btn-sm">إرسال للموافقة</button></form>@endif
    @if ($canDoc ?? false)<form method="POST" action="{{ route('admin.documents.list', $v->id) }}" onsubmit="return confirm('إصدار وثيقة رسمية لهذه النسخة؟')">@csrf<button class="btn btn-light btn-sm">إصدار وثيقة رسمية</button></form>@endif
    <form method="POST" action="{{ route('admin.lists.new', $v->id) }}">@csrf<button class="btn btn-dark btn-sm">نسخة جديدة للتعديل</button></form>
    @foreach ($others as $o)<a class="btn btn-light btn-sm" href="{{ route('admin.lists.show', $v->id) }}?with={{ $o->id }}">قارن مع نسخة {{ $o->version_no }}</a>@endforeach
</div>
@if ($compare)
<div class="mb-4 rounded bg-white p-3 shadow"><b>المقارنة</b> (المقارَن ← الحالية): مشترك {{ $compare['same'] }}
    <div>أُضيف: @forelse ($compare['added'] as $m){{ $m->full_name }} ({{ $m->national_id }})، @empty لا شيء @endforelse</div>
    <div>أُزيل: @forelse ($compare['removed'] as $m){{ $m->full_name }} ({{ $m->national_id }})، @empty لا شيء @endforelse</div></div>
@endif
@if ($v->status === 'draft')
<form method="POST" action="{{ route('admin.lists.members.add', $v->id) }}" class="mb-3 flex gap-2">@csrf<input name="national_id" placeholder="رقم الهوية" dir="ltr" class="rounded border p-2"><button class="btn btn-primary">إضافة</button></form>
@endif
@foreach ($members as $m)
<div class="mb-1 flex items-center justify-between rounded bg-white p-2 shadow"><span>{{ $m->full_name }} <span class="text-sm text-slate-500" dir="ltr">{{ $m->national_id }}</span></span>
    @if ($v->status === 'draft')<form method="POST" action="{{ route('admin.lists.members.remove', [$v->id, $m->id]) }}">@csrf @method('DELETE')<button class="text-sm text-red-700">إزالة</button></form>@endif</div>
@endforeach
@endsection
