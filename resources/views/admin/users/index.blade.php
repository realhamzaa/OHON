@extends('layouts.app')
@section('title', 'الموظفون')
@section('width', 'max-w-5xl')
@section('content')
<h1 class="mb-4 text-xl font-bold">الموظفون</h1>
<form method="POST" action="{{ route('admin.users.store') }}" class="mb-4 space-y-2 rounded-lg bg-white p-4 shadow">
    @csrf
    <h2 class="font-bold">إضافة موظف</h2>
    <div class="grid gap-2 sm:grid-cols-2">
        <x-field name="name" label="الاسم" required /><x-field name="email" type="email" label="البريد الإلكتروني" dir="ltr" required />
        <x-field name="username" label="اسم المستخدم (اختياري)" dir="ltr" /><x-field name="password" type="password" label="كلمة مرور مؤقتة (8 أحرف على الأقل)" dir="ltr" required />
        <div><label class="mb-1 block text-sm font-medium">الدور</label>
            <select name="template" class="w-full rounded border border-slate-300 bg-white p-2">@foreach ($templates as $k => $t)<option value="{{ $k }}">{{ $t['name'] }}</option>@endforeach</select></div>
        <div><label class="mb-1 block text-sm font-medium">المركز (فارغ = كل المراكز)</label>
            <select name="center_id" class="w-full rounded border border-slate-300 bg-white p-2"><option value="">-- كل المراكز --</option>@foreach ($centers as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
    </div>
    <button class="rounded bg-emerald-700 px-4 py-2 text-white">إنشاء</button>
</form>
<div class="overflow-x-auto rounded-lg bg-white shadow"><table class="w-full text-right text-sm">
    <thead class="bg-slate-50"><tr><th class="p-2">الاسم</th><th class="p-2">الدور</th><th class="p-2">المركز</th><th class="p-2">الحالة</th><th class="p-2">آخر دخول</th></tr></thead>
    <tbody>@foreach ($rows as $m)
        <tr class="border-t"><td class="p-2"><a class="text-emerald-800 underline" href="{{ route('admin.users.show', $m->user) }}">{{ $m->user->name }}</a><div class="text-slate-500" dir="ltr">{{ $m->user->username ?: $m->user->email }}</div></td>
            <td class="p-2">{{ $m->role->name }}</td><td class="p-2">{{ $m->center?->name ?? 'كل المراكز' }}</td>
            <td class="p-2">{{ $m->user->is_active ? 'فعّال' : 'معطّل' }}</td><td class="p-2" dir="ltr">{{ $m->user->last_login_at?->format('Y-m-d H:i') ?? '-' }}</td></tr>
    @endforeach</tbody></table></div>
@endsection
