@extends('layouts.app')
@section('title', $u->name)
@section('width', 'max-w-4xl')
@section('content')
<div class="space-y-4">
<div class="rounded-lg bg-white p-4 shadow">
    <h1 class="text-xl font-bold">{{ $u->name }}</h1>
    <div class="text-slate-600" dir="ltr">{{ $u->email }} {{ $u->username ? '· '.$u->username : '' }}</div>
    <div class="mt-1 text-sm">الدور: {{ $m->role->name }} · الحالة: {{ $u->is_active ? 'فعّال' : 'معطّل' }}</div>
    <div class="mt-3 flex flex-wrap gap-2">
        @if ($u->is_active)
            <form method="POST" action="{{ route('admin.users.deactivate', $u) }}" onsubmit="return confirm('تعطيل الحساب وإنهاء جلساته؟')">@csrf<button class="rounded bg-red-700 px-3 py-1 text-white">تعطيل</button></form>
        @else
            <form method="POST" action="{{ route('admin.users.reactivate', $u) }}">@csrf<button class="rounded bg-emerald-700 px-3 py-1 text-white">تفعيل</button></form>
        @endif
        <form method="POST" action="{{ route('admin.users.sessions.terminate', $u) }}">@csrf<button class="rounded bg-slate-800 px-3 py-1 text-white">إنهاء كل الجلسات</button></form>
    </div>
    <form method="POST" action="{{ route('admin.users.password', $u) }}" class="mt-3 flex flex-wrap gap-2 border-t pt-3">
        @csrf
        <input name="password" type="password" dir="ltr" placeholder="كلمة مرور مؤقتة جديدة" class="rounded border border-slate-300 p-2">
        <button class="rounded bg-slate-200 px-3 py-1">تعيين كلمة مرور مؤقتة</button>
    </form>
</div>
<div class="rounded-lg bg-white p-4 shadow"><h2 class="mb-2 font-bold">الجلسات والأجهزة</h2>
    @forelse ($sessions as $s)
        <div class="flex flex-wrap items-center justify-between gap-2 border-t py-2 text-sm">
            <div dir="ltr">{{ $s->ip_address }} · {{ \Illuminate\Support\Str::limit($s->user_agent, 70) }} · {{ \Carbon\Carbon::createFromTimestamp($s->last_activity)->format('Y-m-d H:i') }}</div>
            <form method="POST" action="{{ route('admin.users.session.terminate', [$u, $s->id]) }}">@csrf @method('DELETE')<button class="rounded bg-red-100 px-2 py-1 text-red-800">إنهاء</button></form>
        </div>
    @empty <p class="text-sm text-slate-500">لا توجد جلسات نشطة.</p> @endforelse
</div>
<div class="rounded-lg bg-white p-4 shadow"><h2 class="mb-2 font-bold">آخر محاولات الدخول</h2>
    @forelse ($attempts as $a)
        <div class="border-t py-1 text-sm" dir="ltr">{{ $a->created_at }} · {{ $a->successful ? 'OK' : 'FAILED' }} · {{ $a->ip_address }}</div>
    @empty <p class="text-sm text-slate-500">لا يوجد.</p> @endforelse
</div>
</div>
@endsection
