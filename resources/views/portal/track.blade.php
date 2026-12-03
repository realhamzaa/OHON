@extends('layouts.app')
@section('title', 'متابعة طلب')
@section('content')
<form method="POST" action="{{ route('portal.track.check') }}" class="card space-y-3">@csrf
    <h1 class="text-xl font-bold">متابعة طلب</h1>
    <x-field name="code" label="رمز المتابعة" dir="ltr" required />
    <x-field name="national_id" label="رقم الهوية" dir="ltr" required />
    <button class="btn btn-primary">بحث</button>
</form>
@if ($searched)
<div class="card mt-4">
    @if ($res)
        <p>الحالة: <b>{{ ['pending' => 'قيد المراجعة', 'approved' => 'تمت الموافقة', 'rejected' => 'مرفوض'][$res->status] }}</b> · <span dir="ltr">{{ $res->created_at }}</span></p>
        @if ($res->note)<p class="mt-1 text-sm text-slate-700">سبب الرفض: {{ $res->note }}</p>@endif
    @else
        <p class="text-red-800">لا يوجد طلب مطابق. تأكد من الرمز ورقم الهوية.</p>
    @endif
</div>
@endif
@endsection
