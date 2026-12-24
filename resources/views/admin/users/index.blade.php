@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('الموظفون'))
@section('width', 'max-w-5xl')
@section('content')
<x-page-heading :title="\App\Support\LocalizedText::display('الموظفون')" />
<x-action-drawer :label="__('إضافة موظف')" :open="$errors->any()" class="mb-4">
<form method="POST" enctype="multipart/form-data" action="{{ route('admin.users.store') }}" class="space-y-3">
    @csrf
    <div class="grid gap-2 sm:grid-cols-2">
        <x-field name="name" label="{{ \App\Support\LocalizedText::display('الاسم') }}" required /><x-field name="email" type="email" label="{{ \App\Support\LocalizedText::display('البريد الإلكتروني') }}" dir="ltr" required />
        <x-field name="username" label="{{ \App\Support\LocalizedText::display('اسم المستخدم (اختياري') }})" dir="ltr" /><x-field name="password" type="password" label="{{ \App\Support\LocalizedText::display('كلمة مرور مؤقتة (8 أحرف على الأقل') }})" dir="ltr" required />
        <div><label class="mb-1 block text-sm font-medium">{{ \App\Support\LocalizedText::display('الدور') }}</label>
            <select name="template" class="w-full rounded border border-slate-300 bg-white p-2">@foreach ($templates as $k => $t)<option value="{{ $k }}" @selected(old('template') === $k)>{{ __($t['name']) }}</option>@endforeach</select></div>
        <div><label class="mb-1 block text-sm font-medium">{{ __('المركز') }}</label>
            <select name="center_id" required class="w-full rounded border border-slate-300 bg-white p-2"><option value="">{{ __('اختر') }}</option>@foreach ($centers as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
    </div>
    <x-employee-profile :organization="$organization" uid="admin-new-employee" />
    <button class="btn btn-primary">{{ \App\Support\LocalizedText::display('إنشاء') }}</button>
</form>
</x-action-drawer>
<form method="GET" class="card filter-bar">
    <label class="min-w-0 flex-1">{{ __('بحث') }}<input name="q" value="{{ request('q') }}" class="mt-1 w-full" /></label>
    <label>{{ __('الترتيب') }}<select name="sort" class="mt-1 block w-full"><option value="name">{{ __('الاسم') }}</option><option value="recent" @selected(request('sort') === 'recent')>{{ __('آخر دخول') }}</option></select></label>
    <button class="btn btn-primary">{{ __('بحث') }}</button>
</form>
<div class="data-panel"><table class="w-full text-start text-sm">
    <thead class="bg-slate-50"><tr><th class="p-2">{{ \App\Support\LocalizedText::display('الاسم') }}</th><th class="p-2">{{ \App\Support\LocalizedText::display('الدور') }}</th><th class="p-2">{{ \App\Support\LocalizedText::display('المركز') }}</th><th class="p-2">{{ \App\Support\LocalizedText::display('الحالة') }}</th><th class="p-2">{{ \App\Support\LocalizedText::display('آخر دخول') }}</th></tr></thead>
    <tbody>@forelse ($rows as $m)
        <tr class="border-t"><td class="p-2"><a class="text-emerald-800 underline" href="{{ route('admin.users.show', $m->user) }}">{{ $m->user->name }}</a><div class="text-slate-500" dir="ltr">{{ $m->user->username ?: $m->user->email }}</div></td>
            <td class="p-2">{{ \App\Support\LocalizedText::display($m->role->name) }}</td><td class="p-2">{{ $m->center?->name ?? \App\Support\LocalizedText::display('كل المراكز') }}</td>
            <td class="p-2">{{ $m->user->is_active ? \App\Support\LocalizedText::display('فعّال') : \App\Support\LocalizedText::display('معطّل') }}</td><td class="p-2" dir="ltr">{{ $m->user->last_login_at?->format('Y-m-d H:i') ?? '-' }}</td></tr>
    @empty
        <tr><td colspan="5">{{ __('لا توجد نتائج مطابقة.') }}</td></tr>
    @endforelse</tbody></table></div>
<div class="mt-4">{{ $rows->links() }}</div>
@endsection
