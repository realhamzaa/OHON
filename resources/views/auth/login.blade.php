@extends('layouts.app')
@section('title', __('تسجيل الدخول'))
@section('width', 'max-w-5xl')
@section('content')
<div class="signin-layout">
    <section class="signin-brand">
        <x-brand :href="url('/')" />
        <div>
            <p class="signin-system">{{ __('نظام إدارة المساعدات') }}</p>
            <p>{{ __('إدارة المستفيدين والحملات والتوزيع من مكان واحد.') }}</p>
        </div>
        <span class="signin-art" aria-hidden="true"><i></i><i></i><i></i></span>
    </section>
    <section class="signin-form" aria-labelledby="signin-title">
        <h1 id="signin-title">{{ __('تسجيل الدخول') }}</h1>
        <p>{{ __('سجّل دخولك للمتابعة') }}</p>
        <form method="POST" action="{{ route('login') }}">
            @csrf
            <x-field name="login" :label="__('اسم المستخدم أو البريد الإلكتروني')" autocomplete="username" autocapitalize="none" dir="ltr" required autofocus />
            <div>
                <x-field name="password" type="password" :label="__('كلمة المرور')" autocomplete="current-password" dir="ltr" required />
            </div>
            <button class="btn btn-primary w-full">{{ __('دخول') }}</button>
        </form>
    </section>
</div>
@endsection
