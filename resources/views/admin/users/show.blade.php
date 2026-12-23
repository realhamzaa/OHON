@extends('layouts.app')
@section('title', $u->name)
@section('width', 'max-w-4xl')
@section('content')
<x-back-link :href="route('admin.users.index')" class="mb-2" />
<div class="space-y-4">
<div class="card">
    <h1 class="text-xl font-bold">{{ $u->name }}</h1>
    <div class="text-slate-600" dir="ltr">{{ $u->email }} {{ $u->username ? '· '.$u->username : '' }}</div>
    <div class="mt-1 text-sm">{{ \App\Support\LocalizedText::display('الدور') }}: {{ \App\Support\LocalizedText::display($m->role->name) }} · {{ \App\Support\LocalizedText::display('الحالة') }}: {{ $u->is_active ? \App\Support\LocalizedText::display('فعّال') : \App\Support\LocalizedText::display('معطّل') }}</div>
    <div class="mt-3 flex flex-wrap gap-2">
        @if ($u->is_active)
            <form method="POST" action="{{ route('admin.users.deactivate', $u) }}" data-confirm="{{ __('تعطيل الحساب وإنهاء جلساته؟') }}">@csrf<button class="btn btn-danger btn-sm">{{ \App\Support\LocalizedText::display('تعطيل') }}</button></form>
        @else
            <form method="POST" action="{{ route('admin.users.reactivate', $u) }}">@csrf<button class="btn btn-primary btn-sm">{{ \App\Support\LocalizedText::display('تفعيل') }}</button></form>
        @endif
        <form method="POST" action="{{ route('admin.users.sessions.terminate', $u) }}">@csrf<button class="btn btn-dark btn-sm">{{ \App\Support\LocalizedText::display('إنهاء كل الجلسات') }}</button></form>
    </div>
    <form method="POST" action="{{ route('admin.users.password', $u) }}" class="mt-3 flex flex-wrap gap-2 border-t pt-3">
        @csrf
        <input name="password" type="password" dir="ltr" placeholder="{{ \App\Support\LocalizedText::display('كلمة مرور مؤقتة جديدة') }}" class="rounded border border-slate-300 p-2">
        <button class="btn btn-light btn-sm">{{ \App\Support\LocalizedText::display('تعيين كلمة مرور مؤقتة') }}</button>
    </form>
</div>
<div class="card"><h2 class="mb-2 font-bold">{{ \App\Support\LocalizedText::display('الجلسات والأجهزة') }}</h2>
    @forelse ($sessions as $s)
        <div class="flex flex-wrap items-center justify-between gap-2 border-t py-2 text-sm">
            <div dir="ltr">{{ $s->ip_address }} · {{ \Illuminate\Support\Str::limit($s->user_agent, 70) }} · {{ \Carbon\Carbon::createFromTimestamp($s->last_activity)->format('Y-m-d H:i') }}</div>
            <form method="POST" action="{{ route('admin.users.session.terminate', [$u, $s->id]) }}">@csrf @method('DELETE')<button class="rounded bg-red-100 px-2 py-1 text-red-800">{{ \App\Support\LocalizedText::display('إنهاء') }}</button></form>
        </div>
    @empty <p class="text-sm text-slate-500">{{ \App\Support\LocalizedText::display('لا توجد جلسات نشطة.') }}</p> @endforelse
</div>
<div class="card"><h2 class="mb-2 font-bold">{{ \App\Support\LocalizedText::display('آخر محاولات الدخول') }}</h2>
    @forelse ($attempts as $a)
        <div class="border-t py-1 text-sm" dir="ltr">{{ $a->created_at }} · {{ $a->successful ? 'OK' : 'FAILED' }} · {{ $a->ip_address }}</div>
    @empty <p class="text-sm text-slate-500">{{ \App\Support\LocalizedText::display('لا يوجد.') }}</p> @endforelse
</div>
</div>
@if ($m->center_id)
    <x-action-drawer :label="__('تعديل ملف موظف')">
        <form method="POST" enctype="multipart/form-data" action="{{ route('admin.users.profile',$u) }}" class="space-y-3">
            @csrf @method('PATCH')
            <x-employee-profile :organization="$m->organization_id" :person="$u" uid="employee-edit" :photo-url="$u->photo_path ? route('admin.users.photo',$u) : null" with-name />
            <button class="btn btn-primary">{{ __('حفظ') }}</button>
        </form>
    </x-action-drawer>
    <x-action-drawer :label="__('تغيير دور الموظف')">
        <form method="POST" action="{{ route('admin.users.role',$u) }}" class="space-y-3">
            @csrf
            <x-select name="template" :label="__('الدور')" :options="collect($templates)->map(fn ($role)=>__($role['name']))" required />
            <button class="btn btn-primary">{{ __('حفظ') }}</button>
        </form>
    </x-action-drawer>
@endif
@endsection
