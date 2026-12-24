@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('متابعة طلب'))
@section('content')
<form method="POST" action="{{ route('portal.track.check') }}" class="card space-y-3">@csrf
    <h1 class="text-xl font-bold">{{ \App\Support\LocalizedText::display('متابعة طلب') }}</h1>
    <x-field name="code" label="{{ \App\Support\LocalizedText::display('رمز المتابعة') }}" dir="ltr" required />
    <x-field name="national_id" label="{{ \App\Support\LocalizedText::display('رقم الهوية') }}" dir="ltr" required />
    <button class="btn btn-primary">{{ \App\Support\LocalizedText::display('بحث') }}</button>
</form>
@if ($searched)
<div class="card mt-4">
    @if ($res)
        <p>{{ \App\Support\LocalizedText::display('الحالة') }}: <b>{{ ['pending' => \App\Support\LocalizedText::display('قيد المراجعة'), 'approved' => \App\Support\LocalizedText::display('تمت الموافقة'), 'rejected' => \App\Support\LocalizedText::display('مرفوض')][$res->status] }}</b> · <span dir="ltr">{{ $res->created_at }}</span></p>
        @if ($res->note)<p class="mt-1 text-sm text-slate-700">{{ \App\Support\LocalizedText::display('سبب الرفض') }}: {{ $res->note }}</p>@endif
    @else
        <p class="text-red-800">{{ \App\Support\LocalizedText::display('لا يوجد طلب مطابق. تأكد من الرمز ورقم الهوية.') }}</p>
    @endif
</div>
@endif
@endsection
