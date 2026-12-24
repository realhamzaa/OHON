@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('اختيار المنظمة'))
@section('content')
<x-page-heading :title="\App\Support\LocalizedText::display('اختر المنظمة التي تعمل عليها')" />
<div class="space-y-2">
    @foreach ($orgs as $m)
        <form method="POST" action="{{ route('org.switch') }}" class="card flex items-center justify-between gap-2">
            @csrf
            <input type="hidden" name="organization_id" value="{{ $m->organization_id }}">
            <span class="font-semibold">{{ $m->organization->name }} @if ($current === $m->organization_id)<span class="text-sm text-emerald-700">({{ \App\Support\LocalizedText::display('الحالية') }})</span>@endif</span>
            <button class="btn btn-primary">{{ \App\Support\LocalizedText::display('اختيار') }}</button>
        </form>
    @endforeach
</div>
@endsection
