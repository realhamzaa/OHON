@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('الإشعارات'))
@section('content')
<div class="mb-3 flex items-center justify-between"><h1 class="text-xl font-bold">{{ \App\Support\LocalizedText::display('الإشعارات') }}</h1>
    <form method="POST" action="{{ route('admin.notifications.read') }}">@csrf<button class="btn btn-light btn-sm">{{ \App\Support\LocalizedText::display('تعليم الكل كمقروء') }}</button></form></div>
@forelse ($rows as $n)
    <div class="mb-2 card !p-3 {{ $n->read_at ? 'opacity-60' : '' }}">
        <b>{{ \App\Support\LocalizedText::display($n->title) }}</b>
        @if ($n->body)<p class="text-sm text-slate-600">{{ \App\Support\LocalizedText::display($n->body) }}</p>@endif
        <div class="text-xs text-slate-500">{{ substr((string) $n->created_at, 0, 16) }} @if ($n->url) · <a class="text-emerald-700 underline" href="{{ $n->url }}">{{ \App\Support\LocalizedText::display('فتح') }}</a>@endif</div>
    </div>
@empty
    <p class="empty">{{ \App\Support\LocalizedText::display('لا توجد إشعارات.') }}</p>
@endforelse
@endsection
