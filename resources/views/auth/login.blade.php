@extends('layouts.app')
@section('title', 'تسجيل الدخول')
@section('content')
<form method="POST" action="{{ route('login') }}" class="space-y-4 rounded-lg bg-white p-6 shadow">
    @csrf
    <h1 class="text-xl font-bold">تسجيل الدخول</h1>
    <div>
        <label for="login" class="mb-1 block text-sm font-medium">اسم المستخدم أو البريد الإلكتروني</label>
        <input id="login" name="login" type="text" value="{{ old('login') }}" autocomplete="username" autocapitalize="none" required autofocus
               class="w-full rounded border border-slate-300 p-3 text-base" dir="ltr">
        @error('login')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="password" class="mb-1 block text-sm font-medium">كلمة المرور</label>
        <input id="password" name="password" type="password" required
               class="w-full rounded border border-slate-300 p-3 text-base" dir="ltr">
        @error('password')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
    </div>
    <button class="w-full rounded bg-emerald-700 p-3 text-lg font-semibold text-white">دخول</button>
</form>
@endsection
