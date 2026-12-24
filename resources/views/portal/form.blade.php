@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('طلب تسجيل / تحديث'))
@section('content')
<form method="POST" action="{{ route('portal.submit') }}" class="card space-y-4">@csrf
    <h1 class="text-xl font-bold">{{ \App\Support\LocalizedText::display('طلب تسجيل أو تحديث بيانات') }}</h1>
    <div class="sr-only" aria-hidden="true"><label>website <input name="website" tabindex="-1" autocomplete="off"></label></div>
    <div><label class="mb-1 block text-sm font-medium">{{ \App\Support\LocalizedText::display('نوع الطلب') }}</label>
        <select name="type" class="w-full"><option value="register" @selected(old('type') === 'register')>{{ \App\Support\LocalizedText::display('تسجيل جديد') }}</option><option value="update" @selected(old('type') === 'update')>{{ \App\Support\LocalizedText::display('تحديث بياناتي') }}</option></select></div>
    <x-field name="full_name" label="{{ \App\Support\LocalizedText::display('الاسم الكامل') }}" required />
    <x-field name="national_id" label="{{ \App\Support\LocalizedText::display('رقم الهوية') }}" dir="ltr" required />
    <x-field name="phone" label="{{ \App\Support\LocalizedText::display('رقم الهاتف') }}" dir="ltr" required />
    <div><label class="mb-1 block text-sm font-medium">{{ \App\Support\LocalizedText::display('الجنس') }}</label><select name="gender" class="w-full"><option value="">-</option><option value="male">{{ \App\Support\LocalizedText::display('ذكر') }}</option><option value="female">{{ \App\Support\LocalizedText::display('أنثى') }}</option></select></div>
    <x-field name="date_of_birth" type="date" label="{{ \App\Support\LocalizedText::display('تاريخ الميلاد') }}" />
    <fieldset class="rounded border border-slate-200 p-3"><legend class="px-1 text-sm font-medium">{{ \App\Support\LocalizedText::display('عنوان السكن') }}</legend>
        <x-address-fields :nodes="$geoNodes" uid="pt" /></fieldset>
    <div><label class="mb-1 block text-sm font-medium">{{ \App\Support\LocalizedText::display('ملاحظات') }}</label><textarea name="note" rows="3" class="w-full">{{ old('note') }}</textarea></div>
    <button class="btn btn-primary px-6">{{ \App\Support\LocalizedText::display('إرسال الطلب') }}</button>
</form>
@endsection
