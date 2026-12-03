@extends('layouts.app')
@section('title', 'بياناتي')
@section('content')
<form method="POST" action="{{ route('portal.me.check') }}" class="card space-y-3">@csrf
    <h1 class="text-xl font-bold">عرض بياناتي</h1>
    <x-field name="national_id" label="رقم الهوية" dir="ltr" required />
    <x-field name="phone" label="رقم الهاتف المسجّل" dir="ltr" required />
    <button class="btn btn-primary">عرض</button>
</form>
@if ($searched)
<div class="card mt-4">
    @if ($info)
        <dl class="grid gap-2 text-sm sm:grid-cols-2">
            <div><dt class="text-slate-500">الاسم</dt><dd>{{ $info['name'] }}</dd></div>
            <div><dt class="text-slate-500">رقم المستفيد</dt><dd dir="ltr">{{ $info['number'] }}</dd></div>
            <div><dt class="text-slate-500">الحالة</dt><dd>{{ $info['active'] ? 'فعّال' : 'غير فعّال' }}</dd></div>
            <div><dt class="text-slate-500">العنوان</dt><dd>{{ $info['address'] ?: '-' }}</dd></div>
        </dl>
        @if ($info['entitlements'])<h2 class="mt-3 font-bold">آخر الاستحقاقات</h2>@foreach ($info['entitlements'] as [$n, $s])<div class="border-t py-1 text-sm">{{ $n }} · {{ ['open' => 'مفتوح', 'partial' => 'جزئي', 'complete' => 'مكتمل', 'closed' => 'مغلق'][$s] ?? $s }}</div>@endforeach @endif
        <p class="mt-3 text-xs text-slate-500">لتعديل أي بيانات أرسل «طلب تحديث» وسيراجعه الموظفون.</p>
    @else
        <p class="text-red-800">لم نجد سجلاً مطابقاً. تأكد من رقم الهوية ورقم الهاتف المسجّل.</p>
    @endif
</div>
@endif
@endsection
