@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('بياناتي'))
@section('content')
<form method="POST" action="{{ route('portal.me.check') }}" class="card space-y-3">@csrf
    <h1 class="text-xl font-bold">{{ \App\Support\LocalizedText::display('عرض بياناتي') }}</h1>
    <x-field name="national_id" label="{{ \App\Support\LocalizedText::display('رقم الهوية') }}" dir="ltr" required />
    <label class="block">{{ __('رقم الهاتف المسجّل') }}<input type="tel" name="phone" dir="ltr" class="mt-1 block w-full" autocomplete="off" maxlength="30" required></label>
    <label class="block">{{ __('تاريخ الميلاد') }}<input type="date" name="birth" class="mt-1 block w-full" autocomplete="off" required></label>
    <button class="btn btn-primary">{{ \App\Support\LocalizedText::display('عرض') }}</button>
</form>
@if ($searched)
<div class="card mt-4">
    @if ($info)
        <dl class="grid gap-2 text-sm sm:grid-cols-2">
            <div><dt class="text-slate-500">{{ \App\Support\LocalizedText::display('الاسم') }}</dt><dd>{{ $info['name'] }}</dd></div>
            <div><dt class="text-slate-500">{{ \App\Support\LocalizedText::display('رقم المستفيد') }}</dt><dd dir="ltr">{{ $info['number'] }}</dd></div>
            <div><dt class="text-slate-500">{{ \App\Support\LocalizedText::display('الحالة') }}</dt><dd>{{ $info['active'] ? \App\Support\LocalizedText::display('فعّال') : \App\Support\LocalizedText::display('غير فعّال') }}</dd></div>
            <div><dt class="text-slate-500">{{ \App\Support\LocalizedText::display('العنوان') }}</dt><dd>{{ $info['address'] ?: '-' }}</dd></div>
        </dl>
        @if ($info['entitlements'])<h2 class="mt-3 font-bold">{{ \App\Support\LocalizedText::display('آخر الاستحقاقات') }}</h2>@foreach ($info['entitlements'] as [$n, $s])<div class="border-t py-1 text-sm">{{ $n }} · {{ ['open' => \App\Support\LocalizedText::display('مفتوح'), 'partial' => \App\Support\LocalizedText::display('جزئي'), 'complete' => \App\Support\LocalizedText::display('مكتمل'), 'closed' => \App\Support\LocalizedText::display('مغلق')][$s] ?? $s }}</div>@endforeach @endif
        <p class="mt-3 text-xs text-slate-500">{{ \App\Support\LocalizedText::display('لتعديل أي بيانات أرسل') }} «{{ \App\Support\LocalizedText::display('طلب تحديث') }}» {{ \App\Support\LocalizedText::display('وسيراجعه الموظفون.') }}</p>
    @else
        <p class="text-red-800">{{ __('تعذّر التحقق. راجع البيانات أو أرسل طلبًا للمراجعة اليدوية.') }}</p>
    @endif
</div>
@endif
@endsection
