@extends('layouts.app')
@section('title', 'تغيير كلمة المرور')
@section('content')
<form method="POST" action="{{ route('password.change') }}" class="space-y-4 rounded-lg bg-white p-6 shadow">
    @csrf
    @method('PUT')
    <h1 class="text-xl font-bold">تغيير كلمة المرور</h1>
    @if (auth()->user()->must_change_password)
        <p class="rounded bg-amber-100 p-3 text-sm">يجب تغيير كلمة المرور المؤقتة قبل المتابعة.</p>
    @endif
    @foreach ([['current_password', 'كلمة المرور الحالية'], ['password', 'كلمة المرور الجديدة (8 أحرف على الأقل)'], ['password_confirmation', 'تأكيد كلمة المرور الجديدة']] as [$name, $label])
        <div>
            <label for="{{ $name }}" class="mb-1 block text-sm font-medium">{{ $label }}</label>
            <input id="{{ $name }}" name="{{ $name }}" type="password" required class="w-full rounded border border-slate-300 p-3 text-base" dir="ltr">
            @error($name)<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>
    @endforeach
    <button class="w-full rounded bg-emerald-700 p-3 text-lg font-semibold text-white">حفظ</button>
</form>
@endsection
