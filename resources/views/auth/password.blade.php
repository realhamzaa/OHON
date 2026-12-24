@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('تغيير كلمة المرور'))
@section('content')
<form method="POST" action="{{ route('password.change') }}" class="card mx-auto mt-4 max-w-md space-y-4 !p-6">
    @csrf
    @method('PUT')
    <h1>{{ \App\Support\LocalizedText::display('تغيير كلمة المرور') }}</h1>
    @if (auth()->user()->must_change_password)
        <p class="rounded-lg bg-amber-100 p-3 text-sm text-amber-900">{{ \App\Support\LocalizedText::display('يجب تغيير كلمة المرور المؤقتة قبل المتابعة.') }}</p>
    @endif
    @foreach ([['current_password', \App\Support\LocalizedText::display('كلمة المرور الحالية')], ['password', \App\Support\LocalizedText::display('كلمة المرور الجديدة (8 أحرف على الأقل)')], ['password_confirmation', \App\Support\LocalizedText::display('تأكيد كلمة المرور الجديدة')]] as [$name, $label])
        <div>
            <label for="{{ $name }}" class="mb-1 block text-sm font-medium">{{ $label }}</label>
            <input id="{{ $name }}" name="{{ $name }}" type="password" required class="w-full text-base" dir="ltr">
            @error($name)<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
    @endforeach
    <button class="btn btn-primary w-full !py-3 text-lg">{{ \App\Support\LocalizedText::display('حفظ') }}</button>
</form>
@endsection
