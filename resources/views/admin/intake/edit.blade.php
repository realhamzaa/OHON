@extends('layouts.app')
@section('title', __('متطلبات البيانات'))
@section('width', 'max-w-3xl')
@section('content')
<x-page-heading :title="__('متطلبات البيانات')" />
<form method="POST" action="{{ route('admin.intake.save') }}" class="card space-y-4">
    @csrf
    @method('PUT')
    <p>{{ __('تنطبق هذه الإعدادات على نموذج تسجيل البيانات وقالب Excel ومعاينة الاستيراد. رقم الهوية والاسم مطلوبان في كل تسجيل جديد.') }}</p>
    <fieldset class="space-y-3">
        <legend class="font-semibold">{{ __('اختر الحقول الإلزامية') }}</legend>
        @foreach (\App\Modules\Beneficiaries\Services\IntakePolicy::OPTIONAL as $field => $label)
            <label class="flex items-center gap-2">
                <input type="checkbox" name="required[]" value="{{ $field }}" @checked(in_array($field, $required, true))>
                {{ __($label) }}
            </label>
        @endforeach
    </fieldset>
    <p class="text-sm">{{ __(\App\Modules\Beneficiaries\Services\IntakePolicy::PHONE_MESSAGE) }}</p>
    <p class="text-sm">{{ __('إذا جعلت تاريخ الميلاد إلزاميًا، يُطلب أيضًا لكل ابن أو ابنة تضيفهم.') }}</p>
    <p class="text-sm">{{ __(\App\Modules\Beneficiaries\Services\IntakePolicy::IDENTITY_MESSAGE) }}</p>
    <button class="btn btn-primary">{{ __('حفظ') }}</button>
</form>
@endsection
