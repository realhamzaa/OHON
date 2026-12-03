@extends('layouts.app')
@section('title', 'تسجيل الدخول')
@section('content')
<div class="mx-auto mt-6 max-w-md md:mt-16">
    <div class="mb-6 text-center">
        <div class="mx-auto mb-3 grid h-14 w-14 place-items-center rounded-2xl bg-emerald-800 text-2xl font-extrabold text-white shadow">O</div>
        <h1>مرحباً بك في OHON</h1>
        <p class="text-slate-500">سجّل دخولك للمتابعة</p>
    </div>
    <form method="POST" action="{{ route('login') }}" class="card space-y-4 !p-6">
        @csrf
        <div>
            <label for="login" class="mb-1 block text-sm font-medium">اسم المستخدم أو البريد الإلكتروني</label>
            <input id="login" name="login" type="text" value="{{ old('login') }}" autocomplete="username" autocapitalize="none" required autofocus class="w-full text-base" dir="ltr">
            @error('login')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="password" class="mb-1 block text-sm font-medium">كلمة المرور</label>
            <input id="password" name="password" type="password" required autocomplete="current-password" class="w-full text-base" dir="ltr">
            @error('password')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
        <button class="btn btn-primary w-full !py-3 text-lg">دخول</button>
    </form>
</div>
@endsection
