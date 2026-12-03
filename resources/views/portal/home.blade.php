@extends('layouts.app')
@section('title', 'بوابة المستفيدين')
@section('content')
<h1 class="mb-1 text-xl font-bold">بوابة المستفيدين</h1>
<p class="mb-4 text-sm text-slate-600">{{ $mode === 'lan' ? 'متاحة داخل الشبكة المحلية فقط.' : '' }} الطلبات تُراجَع من الموظفين قبل أي تغيير في السجلات الرسمية.</p>
<div class="grid gap-3 sm:grid-cols-3">
    <a href="{{ route('portal.form') }}" class="card block text-center font-semibold hover:bg-emerald-50">تسجيل جديد أو تحديث بياناتي</a>
    <a href="{{ route('portal.track') }}" class="card block text-center font-semibold hover:bg-emerald-50">متابعة طلب</a>
    <a href="{{ route('portal.me') }}" class="card block text-center font-semibold hover:bg-emerald-50">عرض بياناتي</a>
</div>
<p class="mt-4 text-xs text-slate-500">لحماية خصوصيتك لا تظهر بيانات أي شخص إلا بإدخال رقم هويته ورقم هاتفه المسجّل معاً.</p>
@endsection
