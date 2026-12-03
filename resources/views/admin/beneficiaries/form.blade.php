@extends('layouts.app')
@section('title', $b->exists ? 'تعديل مستفيد' : 'إضافة مستفيد')
@section('content')
<form method="POST" action="{{ $b->exists ? route('admin.beneficiaries.update', $b) : route('admin.beneficiaries.store') }}" class="space-y-4 rounded-lg bg-white p-6 shadow">
    @csrf
    @if ($b->exists) @method('PUT') @endif
    <h1 class="text-xl font-bold">{{ $b->exists ? 'تعديل مستفيد' : 'إضافة مستفيد' }}</h1>
    <x-field name="full_name" label="الاسم الكامل" :value="$b->full_name" required />
    <x-field name="national_id" label="رقم الهوية" :value="$b->national_id" dir="ltr" required />
    <x-field name="phone" label="الهاتف" :value="$b->phone" dir="ltr" />
    <div>
        <label for="gender" class="mb-1 block text-sm font-medium">الجنس</label>
        <select id="gender" name="gender" class="w-full rounded border border-slate-300 bg-white p-2">
            <option value="">-</option>
            <option value="male" @selected(old('gender', $b->gender) === 'male')>ذكر</option>
            <option value="female" @selected(old('gender', $b->gender) === 'female')>أنثى</option>
        </select>
    </div>
    <x-field name="date_of_birth" type="date" label="تاريخ الميلاد" :value="$b->date_of_birth?->format('Y-m-d')" />
    <fieldset class="rounded border border-slate-200 p-3">
        <legend class="px-1 text-sm font-medium">العنوان الخاص (اختياري، يتقدّم على عنوان الأسرة)</legend>
        <x-address-fields :cities="$addrOptions['cities']" :neighborhoods="$addrOptions['neighborhoods']" :centers="$centers" :city-id="$cityId" :neighborhood-id="$nbhId" :line="$b->override_address_line" uid="bn" />
        @if ($b->exists)<p class="mt-2 text-xs text-slate-500">إذا تركت الحقول فارغة يبقى العنوان كما هو.</p>@endif
    </fieldset>
    @if ($b->exists)
        <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $b->is_active))> فعّال</label>
        <p class="text-sm text-slate-600">القيم القديمة تُحفظ في سجل التغييرات.</p>
    @endif
    <button class="btn btn-primary px-6">حفظ</button>
</form>
@endsection
