@extends('layouts.app')
@section('title', $b->exists ? \App\Support\LocalizedText::display('تعديل مستفيد') : \App\Support\LocalizedText::display('إضافة مستفيد'))
@section('content')
<x-page-heading :title="$b->exists ? __('تعديل مستفيد') : __('إضافة مستفيد')">
    <x-slot:actions><x-back-link :href="$b->exists ? route('admin.beneficiaries.show', $b) : route('admin.beneficiaries.index')" /></x-slot:actions>
</x-page-heading>
<form method="POST" action="{{ $b->exists ? route('admin.beneficiaries.update', $b) : route('admin.beneficiaries.store') }}" class="space-y-4 card">
    @csrf
    @if ($b->exists) @method('PUT') @endif
    <div class="grid gap-4 sm:grid-cols-2">
        <x-field name="full_name_ar" label="{{ \App\Support\LocalizedText::display('الاسم بالعربية') }}" :value="$b->full_name_ar" dir="rtl" maxlength="200" />
        <x-field name="full_name_en" label="{{ \App\Support\LocalizedText::display('الاسم بالإنجليزية') }}" :value="$b->full_name_en" dir="ltr" maxlength="200" />
    </div>
    @if ($b->exists && $b->full_name !== $b->full_name_ar && $b->full_name !== $b->full_name_en)
        <p class="text-sm text-slate-600">{{ \App\Support\LocalizedText::display('الاسم المحفوظ سابقًا') }} · <bdi>{{ $b->full_name }}</bdi></p>
    @else
        <p class="text-sm text-slate-600">{{ \App\Support\LocalizedText::display('أدخل الاسم بالعربية أو الإنجليزية.') }}</p>
    @endif
    <div class="grid gap-4 sm:grid-cols-2">
        <x-field name="national_id" label="{{ \App\Support\LocalizedText::display('رقم الهوية') }}" :value="$b->national_id" dir="ltr" required />
        <x-field name="phone" label="{{ \App\Support\LocalizedText::display('الهاتف') }}" :value="$b->phone" dir="ltr" />
    </div>
    <div>
        <label for="gender" class="mb-1 block text-sm font-medium">{{ \App\Support\LocalizedText::display('الجنس') }}</label>
        <select id="gender" name="gender" class="w-full rounded border border-slate-300 bg-white p-2">
            <option value="">-</option>
            <option value="male" @selected(old('gender', $b->gender) === 'male')>{{ \App\Support\LocalizedText::display('ذكر') }}</option>
            <option value="female" @selected(old('gender', $b->gender) === 'female')>{{ \App\Support\LocalizedText::display('أنثى') }}</option>
        </select>
    </div>
    <x-select name="marital_status" :label="__('الحالة الاجتماعية')" :value="$b->marital_status" :options="['single' => __('أعزب'), 'married' => __('متزوج'), 'divorced' => __('مطلق'), 'widowed' => __('أرمل')]" :placeholder="__('غير محدد')" />
    <x-field name="date_of_birth" type="date" label="{{ \App\Support\LocalizedText::display('تاريخ الميلاد') }}" :value="$b->date_of_birth?->format('Y-m-d')" />
    <fieldset class="rounded border border-slate-200 p-3">
        <legend class="px-1 text-sm font-medium">{{ \App\Support\LocalizedText::display('العنوان الخاص (اختياري، يتقدّم على عنوان الأسرة') }})</legend>
        @if ($b->override_area_id && !$geoPath)
            <p class="text-sm">{{ __('الموقع المحفوظ يحتاج إلى مراجعة') }} · {{ $b->overrideArea?->displayName() }}</p>
        @endif
        <x-address-fields :nodes="$geoNodes" :path="$geoPath" :line="$b->override_address_line" uid="bn" />
        @if ($b->exists)<p class="mt-2 text-xs text-slate-500">{{ \App\Support\LocalizedText::display('إذا تركت الحقول فارغة يبقى العنوان كما هو.') }}</p>@endif
    </fieldset>
    @if ($b->exists)
        <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $b->is_active))> {{ \App\Support\LocalizedText::display('فعّال') }}</label>
        <p class="text-sm text-slate-600">{{ \App\Support\LocalizedText::display('القيم القديمة تُحفظ في سجل التغييرات.') }}</p>
    @endif
    <button class="btn btn-primary px-6">{{ \App\Support\LocalizedText::display('حفظ') }}</button>
</form>
@endsection
