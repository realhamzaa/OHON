@extends('layouts.app', ['standalone' => $step !== 'preview'])
@php $title = app()->isLocale('en') ? ($form->title_en ?: $form->title) : $form->title; @endphp
@section('title', $title)
@section('width','max-w-3xl')
@section('content')
<x-page-heading :title="$title" />
<section class="card space-y-4">
@if (in_array($step, ['challenge', 'application', 'update'], true))
    <dl>
        <dt class="text-sm font-medium">{{ __('رقم الهوية') }}</dt>
        <dd><bdi dir="ltr">{{ $identity }}</bdi></dd>
    </dl>
@endif
@if ($step === 'start')
    <form class="space-y-3" method="POST" action="{{ route('forms.registration.store',[$form->id,'start']) }}">
        @csrf
        <x-field name="national_id" :label="__('رقم الهوية')" inputmode="numeric" dir="ltr"
            :maxlength="\App\Modules\Beneficiaries\Services\IntakePolicy::IDENTITY_DIGITS"
            :pattern="\App\Modules\Beneficiaries\Services\IntakePolicy::IDENTITY_PATTERN" required />
        <button class="btn btn-primary">{{ __('متابعة') }}</button>
    </form>
@elseif ($step === 'challenge')
    <h2 class="font-semibold">{{ __('التحقق قبل مراجعة البيانات') }}</h2>
    <p>{{ __('أدخل تاريخ الميلاد ورقم الجوال المسجّلين للتحقّق قبل تعديل بياناتك.') }}</p>
    @if ($failed)
        <p class="rounded border p-2 text-red-700" role="alert">{{ __('تعذّر التحقق. راجع البيانات أو تواصل مع موظف التسجيل.') }}</p>
    @endif
    <form class="space-y-3" method="POST" action="{{ route('forms.registration.store',[$form->id,'challenge']) }}">
        @csrf
        <div class="grid gap-3 sm:grid-cols-2">
            <label class="block">{{ __('تاريخ الميلاد') }}<input type="date" name="birth" class="mt-1 block w-full" autocomplete="off" required></label>
            <label class="block">{{ __('رقم الجوال') }}<input type="tel" name="phone" dir="ltr" class="mt-1 block w-full" autocomplete="off" maxlength="30" required></label>
        </div>
        <button class="btn btn-primary">{{ __('تحقق') }}</button>
    </form>
    <a class="btn btn-light" href="{{ route('forms.fill', $form->id) }}">{{ __('العودة لإدخال رقم الهوية') }}</a>
@elseif ($step === 'preview')
    <fieldset disabled class="space-y-3">
        <legend class="mb-2 font-medium">{{ __('معاينة حقول التسجيل') }}</legend>
        <x-field name="national_id" :label="__('رقم الهوية')" dir="ltr" />
        @include('forms.registration-fields')
    </fieldset>
@else
    <h2 class="font-semibold">{{ $step === 'update' ? __('مراجعة وتعديل البيانات') : __('تعبئة طلب تسجيل') }}</h2>
    @if ($person)
        <p><bdi>{{ $person->displayName() }}</bdi></p>
    @endif
    <form class="space-y-3" method="POST" action="{{ route('forms.registration.store',[$form->id,$step]) }}">
        @csrf
        @include('forms.registration-fields')
        <button class="btn btn-primary">{{ __('مراجعة قبل الإرسال') }}</button>
    </form>
@endif
</section>
@endsection
