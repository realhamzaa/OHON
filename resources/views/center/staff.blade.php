@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('موظفو المركز'))
@section('width', 'max-w-4xl')
@section('content')
<x-page-heading :title="__('موظفو المركز')" :description="$center->name" />
<form method="POST" enctype="multipart/form-data" action="{{ route('center.staff.store') }}" class="mb-4 space-y-2 card">
    @csrf
    <h2 class="font-bold">{{ \App\Support\LocalizedText::display('إضافة موظف توزيع') }}</h2>
    <div class="grid gap-2 sm:grid-cols-2">
        <x-field name="name" label="{{ \App\Support\LocalizedText::display('الاسم') }}" required /><x-field name="email" type="email" label="{{ \App\Support\LocalizedText::display('البريد الإلكتروني') }}" dir="ltr" required />
        <x-field name="username" label="{{ \App\Support\LocalizedText::display('اسم المستخدم (اختياري') }})" dir="ltr" /><x-field name="password" type="password" label="{{ \App\Support\LocalizedText::display('كلمة مرور مؤقتة (8 أحرف على الأقل') }})" dir="ltr" required />
    </div>
    <x-employee-profile :organization="$center->organization_id" uid="center-new-employee" />
    <label class="block text-sm font-semibold">{{ \App\Support\LocalizedText::display('الدور') }}
        <select name="role" class="mt-1 w-full rounded border border-slate-300 p-2">@foreach ($roles as $key => $role)<option value="{{ $key }}">{{ \App\Support\LocalizedText::display($role->name) }}</option>@endforeach</select>
    </label>
    <p class="text-xs text-slate-500">{{ \App\Support\LocalizedText::display('مركزه هو مركزك تلقائياً. لا تستطيع منح دور فيه صلاحيات لا تملكها.') }}</p>
    <button class="btn btn-primary">{{ \App\Support\LocalizedText::display('إنشاء') }}</button>
</form>
<form method="POST" action="{{ route('center.staff.existing') }}" class="mb-4 space-y-2 card">
    @csrf
    <h2 class="font-bold">{{ \App\Support\LocalizedText::display('إضافة موظف موجود في المنظمة') }}</h2>
    <x-field name="login" label="{{ \App\Support\LocalizedText::display('اسم المستخدم أو البريد') }}" dir="ltr" required />
    <label class="block text-sm font-semibold">{{ \App\Support\LocalizedText::display('الدور') }}
        <select name="role" class="mt-1 w-full rounded border border-slate-300 p-2">@foreach ($roles as $key => $role)<option value="{{ $key }}">{{ \App\Support\LocalizedText::display($role->name) }}</option>@endforeach</select>
    </label>
    <button class="btn btn-primary">{{ \App\Support\LocalizedText::display('إضافة إلى مركزي') }}</button>
</form>
<x-table stack>
    <thead class="bg-slate-50"><tr><th class="p-2">{{ \App\Support\LocalizedText::display('الاسم') }}</th><th class="p-2">{{ \App\Support\LocalizedText::display('الدور') }}</th><th class="p-2">{{ \App\Support\LocalizedText::display('الحالة') }}</th><th class="p-2"></th></tr></thead>
    <tbody>
    @foreach ($rows as $m)
        <tr class="border-t">
            <td class="p-2" data-label="{{ \App\Support\LocalizedText::display('الاسم') }}">{{ $m->user->name }}</td><td class="p-2" data-label="{{ \App\Support\LocalizedText::display('الدور') }}">{{ \App\Support\LocalizedText::display($m->role->name) }}</td><td class="p-2" data-label="{{ \App\Support\LocalizedText::display('الحالة') }}"><x-badge :tone="$m->is_active ? 'green' : 'slate'">{{ $m->is_active ? \App\Support\LocalizedText::display('فعّال') : \App\Support\LocalizedText::display('موقوف') }}</x-badge></td>
            <td class="p-2">
                @if ($m->user_id != $me && $m->role->slug === 'distribution_clerk')
                    @if (($accountScopes[$m->user_id] ?? 0) === 1)
                        <x-action-drawer :label="__('تعديل ملف موظف')">
                            <form method="POST" enctype="multipart/form-data" action="{{ route('center.staff.profile',$m->user_id) }}" class="space-y-3">
                                @csrf @method('PATCH')
                                <x-employee-profile :organization="$center->organization_id" :person="$m->user" :uid="'staff-'.$m->user_id" :photo-url="$m->user->photo_path ? route('center.staff.photo',$m->user_id) : null" with-name />
                                <button class="btn btn-primary">{{ __('حفظ') }}</button>
                            </form>
                        </x-action-drawer>
                    @endif
                    <form method="POST" action="{{ route('center.staff.active', [$m->user_id, $m->is_active ? 'off' : 'on']) }}" class="inline" @if ($m->is_active) data-confirm="{!! \App\Support\LocalizedText::javascript('إيقاف هذا الموظف في مركزك؟') !!}" @endif>@csrf<button class="btn btn-sm">{{ $m->is_active ? \App\Support\LocalizedText::display('إيقاف') : \App\Support\LocalizedText::display('تفعيل') }}</button></form>
                    <form method="POST" action="{{ route('center.staff.role', $m->user_id) }}" class="inline-flex gap-1">@csrf<select name="role" class="rounded border border-slate-300 p-1 text-xs">@foreach ($roles as $key => $role)<option value="{{ $key }}" @selected($role->id === $m->role_id)>{{ \App\Support\LocalizedText::display($role->name) }}</option>@endforeach</select><button class="btn btn-sm">{{ \App\Support\LocalizedText::display('تغيير الدور') }}</button></form>
                    <form method="POST" action="{{ route('center.staff.password', $m->user_id) }}" class="inline-flex gap-1">@csrf<input type="password" name="password" placeholder="{{ \App\Support\LocalizedText::display('كلمة مرور مؤقتة جديدة') }}" dir="ltr" class="rounded border border-slate-300 p-1 text-xs" required minlength="8"><button class="btn btn-sm">{{ \App\Support\LocalizedText::display('تعيين') }}</button></form>
                @endif
            </td>
        </tr>
    @endforeach
    </tbody>
</x-table>
@endsection
