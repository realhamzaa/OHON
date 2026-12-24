@extends('layouts.app')
@section('title', __('إنشاء نموذج'))
@section('width', 'max-w-3xl')
@section('content')
<x-back-link :href="route('admin.forms.index')" class="mb-3" />
<x-page-heading :title="__('إنشاء نموذج')" />
<div class="card space-y-4">
    <form method="GET" action="{{ route('admin.forms.editor') }}" class="flex flex-wrap items-end gap-3">
        <x-select name="kind" :label="__('نوع النموذج')" :value="$kind" :options="['general'=>__('نموذج عام'),\App\Modules\Forms\BeneficiaryRegistration::KIND=>__('تسجيل بيانات')]" :placeholder="__('اختر')" required />
        <button class="btn btn-light">{{ __('متابعة') }}</button>
    </form>
    @if ($kind === \App\Modules\Forms\BeneficiaryRegistration::KIND)
        <form method="POST" action="{{ route('admin.forms.save') }}" class="space-y-3 border-t pt-3">
            @csrf
            <input type="hidden" name="kind" value="{{ $kind }}">
            <p>{{ __('حقول تسجيل المستفيد جاهزة. بعد النشر يستطيع الناس تعبئتها من الرابط دون حساب.') }}</p>
            <div class="grid gap-3 sm:grid-cols-2">
                <x-field name="title" :label="__('العنوان بالعربية')" value="تسجيل بيانات المستفيد" maxlength="200" required />
                <x-field name="title_en" :label="__('العنوان بالإنجليزية')" value="Beneficiary registration" maxlength="200" dir="ltr" />
            </div>
            <button class="btn btn-primary">{{ __('حفظ مسودة') }}</button>
        </form>
    @endif
</div>
@endsection
