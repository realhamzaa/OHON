@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('بوابة المستفيدين'))
@section('content')
<x-page-heading :title="\App\Support\LocalizedText::display('بوابة المستفيدين')" />
<p class="mb-4 text-sm text-slate-600">{{ $mode === 'lan' ? \App\Support\LocalizedText::display('متاحة داخل الشبكة المحلية فقط.') : '' }} {{ \App\Support\LocalizedText::display('الطلبات تُراجَع من الموظفين قبل أي تغيير في السجلات الرسمية.') }}</p>
<div class="grid gap-3 sm:grid-cols-3">
    <a href="{{ route('portal.form') }}" class="card block text-center font-semibold hover:bg-emerald-50">{{ \App\Support\LocalizedText::display('تسجيل جديد أو تحديث بياناتي') }}</a>
    <a href="{{ route('portal.track') }}" class="card block text-center font-semibold hover:bg-emerald-50">{{ \App\Support\LocalizedText::display('متابعة طلب') }}</a>
    <a href="{{ route('portal.me') }}" class="card block text-center font-semibold hover:bg-emerald-50">{{ \App\Support\LocalizedText::display('عرض بياناتي') }}</a>
</div>
<p class="mt-4 text-xs text-slate-500">{{ \App\Support\LocalizedText::display('لحماية خصوصيتك لا تظهر بيانات أي شخص إلا بإدخال رقم هويته ورقم هاتفه المسجّل معاً.') }}</p>
@endsection
