@extends('layouts.app')
@section('title', 'طلب تسجيل / تحديث')
@section('content')
<form method="POST" action="{{ route('portal.submit') }}" class="card space-y-4">@csrf
    <h1 class="text-xl font-bold">طلب تسجيل أو تحديث بيانات</h1>
    <div style="position:absolute;left:-9999px" aria-hidden="true"><label>website <input name="website" tabindex="-1" autocomplete="off"></label></div>
    <div><label class="mb-1 block text-sm font-medium">نوع الطلب</label>
        <select name="type" class="w-full"><option value="register" @selected(old('type') === 'register')>تسجيل جديد</option><option value="update" @selected(old('type') === 'update')>تحديث بياناتي</option></select></div>
    <x-field name="full_name" label="الاسم الكامل" required />
    <x-field name="national_id" label="رقم الهوية" dir="ltr" required />
    <x-field name="phone" label="رقم الهاتف" dir="ltr" required />
    <div><label class="mb-1 block text-sm font-medium">الجنس</label><select name="gender" class="w-full"><option value="">-</option><option value="male">ذكر</option><option value="female">أنثى</option></select></div>
    <x-field name="date_of_birth" type="date" label="تاريخ الميلاد" />
    <fieldset class="rounded border border-slate-200 p-3"><legend class="px-1 text-sm font-medium">عنوان السكن</legend>
        <x-address-fields :cities="$addr['cities']" :neighborhoods="$addr['neighborhoods']" :centers="$centers" uid="pt" /></fieldset>
    <div><label class="mb-1 block text-sm font-medium">ملاحظات</label><textarea name="note" rows="3" class="w-full">{{ old('note') }}</textarea></div>
    <button class="btn btn-primary px-6">إرسال الطلب</button>
</form>
@endsection
