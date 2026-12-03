@extends('layouts.app')
@section('title', 'موظفو المركز')
@section('width', 'max-w-4xl')
@section('content')
<h1 class="mb-3 text-xl font-bold">موظفو {{ $center->name }}</h1>
<form method="POST" action="{{ route('center.staff.store') }}" class="mb-4 space-y-2 card">
    @csrf
    <h2 class="font-bold">إضافة موظف توزيع</h2>
    <div class="grid gap-2 sm:grid-cols-2">
        <x-field name="name" label="الاسم" required /><x-field name="email" type="email" label="البريد الإلكتروني" dir="ltr" required />
        <x-field name="username" label="اسم المستخدم (اختياري)" dir="ltr" /><x-field name="password" type="password" label="كلمة مرور مؤقتة (8 أحرف على الأقل)" dir="ltr" required />
    </div>
    <p class="text-xs text-slate-500">الدور: موظف توزيع، ومركزه هو مركزك تلقائياً.</p>
    <button class="btn btn-primary">إنشاء</button>
</form>
<div class="overflow-x-auto card !p-0"><table class="w-full text-right text-sm">
    <thead class="bg-slate-50"><tr><th class="p-2">الاسم</th><th class="p-2">الدور</th><th class="p-2">الحالة</th><th class="p-2"></th></tr></thead>
    <tbody>
    @foreach ($rows as $m)
        <tr class="border-t">
            <td class="p-2">{{ $m->user->name }}</td><td class="p-2">{{ $m->role->name }}</td><td class="p-2">{{ $m->is_active ? 'فعّال' : 'موقوف' }}</td>
            <td class="p-2">
                @if ($m->role->slug === 'distribution_clerk' && $m->user_id != $me)
                    <form method="POST" action="{{ route('center.staff.active', [$m->user_id, $m->is_active ? 'off' : 'on']) }}" class="inline">@csrf<button class="btn btn-sm">{{ $m->is_active ? 'إيقاف' : 'تفعيل' }}</button></form>
                    <form method="POST" action="{{ route('center.staff.password', $m->user_id) }}" class="inline-flex gap-1">@csrf<input type="password" name="password" placeholder="كلمة مرور مؤقتة جديدة" dir="ltr" class="rounded border border-slate-300 p-1 text-xs" required minlength="8"><button class="btn btn-sm">تعيين</button></form>
                @endif
            </td>
        </tr>
    @endforeach
    </tbody>
</table></div>
@endsection
