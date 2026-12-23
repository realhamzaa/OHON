@extends('layouts.app')
@php $title = app()->isLocale('en') ? ($form->title_en ?: $form->title) : $form->title; @endphp
@section('title', $title)
@section('content')
<x-back-link :href="route('admin.forms.index')" class="mb-3" />
<x-page-heading :title="$title" />
<div class="card space-y-3">
    <p>{{ __('تُراجع طلبات التسجيل والتعديل قبل تطبيقها على سجل المستفيد.') }}</p>
    <x-badge>{{ __(\App\Support\Labels::FORM_STATES[$form->status]) }}</x-badge>
    <div class="flex flex-wrap gap-2">
        <a class="btn btn-light" href="{{ route('admin.forms.preview',$form->id) }}">{{ __('معاينة') }}</a>
        @if (app(\App\Modules\Access\Services\AccessService::class)->can(auth()->user(),$form->organization_id,'portal.review'))
            <a class="btn btn-light" href="{{ route('admin.portal.index',['form'=>$form->id]) }}">{{ __('طلبات التسجيل والتعديل') }}</a>
        @endif
        @foreach (\App\Modules\Forms\FormsService::STEPS[$form->status] as $status)
            <form method="POST" action="{{ route('admin.forms.transition',$form->id) }}">
                @csrf
                <button class="btn btn-primary" name="status" value="{{ $status }}">{{ __(\App\Support\Labels::FORM_ACTIONS[$status]) }}</button>
            </form>
        @endforeach
        <form method="POST" action="{{ route('admin.forms.duplicate',$form->id) }}">@csrf<button class="btn btn-light">{{ __('نسخ') }}</button></form>
    </div>
</div>
@if ($form->status === 'published')
<section class="card mt-4 space-y-3" data-form-share>
    <x-field name="published_form_url" :label="__('رابط تعبئة النموذج')" :value="$publicUrl" dir="ltr" readonly />
    <div class="flex flex-wrap gap-2">
        <a href="{{ $publicUrl }}" class="btn btn-primary">{{ __('فتح النموذج المنشور') }}</a>
        <a href="{{ route('admin.forms.print', $form->id) }}" class="btn btn-light">{{ __('رمز QR وقوالب الطباعة') }}</a>
        <button type="button" class="btn btn-light" data-copy-form-link>{{ __('نسخ الرابط') }}</button>
    </div>
    <p role="status" data-link-status data-copied="{{ __('تم نسخ الرابط.') }}" data-selected="{{ __('تم تحديد الرابط. انسخه وأرسله.') }}"></p>
    @if ($lanReady)
        <p class="text-sm">{{ __('شارك الرابط مع الأشخاص على نفس الشبكة. لا يلزم حساب لتعبئة النموذج.') }}</p>
    @else
        <p class="text-sm">{{ __('هذا رابط تجربة على الجهاز الحالي. للمشاركة على الشبكة، افتح OHON بعنوان الخادم عبر HTTPS ثم انسخ الرابط من هنا.') }}</p>
    @endif
</section>
@else
    <p class="mt-3 text-sm">{{ __('يظهر رابط تعبئة النموذج بعد النشر.') }}</p>
@endif
<section class="card mt-4 space-y-4">
    <h2>{{ __('تخصيص النموذج') }}</h2>
    @if (in_array($form->status, ['draft', 'paused'], true))
        @php
            $schema = \App\Modules\Forms\BeneficiaryRegistration::schema($form);
            $hidden = old('revision') !== null ? old('hidden', []) : $schema['hidden'];
            $required = app(\App\Modules\Beneficiaries\Services\IntakePolicy::class)->required($form->organization_id);
        @endphp
        <form data-form-builder data-optional-questions method="POST" action="{{ route('admin.forms.save', $form->id) }}" class="space-y-4">
            @csrf
            <input type="hidden" name="revision" value="{{ $form->revision }}">
            <fieldset class="space-y-2">
                <legend class="font-semibold">{{ __('الحقول التي تريد إخفاءها') }}</legend>
                <p class="text-sm">{{ __('رقم الهوية ثابت. أبقِ حقل اسم واحد على الأقل ظاهرًا.') }}</p>
                <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach (\App\Modules\Forms\BeneficiaryRegistration::CUSTOMIZABLE_FIELDS as $field => $label)
                        <label class="flex items-center gap-2">
                            <input type="checkbox" name="hidden[]" value="{{ $field }}"
                                @disabled(in_array($field, $required, true))
                                @checked(in_array($field, (array) $hidden, true) && !in_array($field, $required, true))>
                            {{ __($label) }}
                            @if (in_array($field, $required, true))<small>{{ __('إلزامي من متطلبات البيانات') }}</small>@endif
                        </label>
                    @endforeach
                </div>
            </fieldset>
            @include('admin.forms.questions', ['fields' => $schema['questions'], 'optional' => true])
            <button class="btn btn-primary">{{ __('حفظ التخصيص') }}</button>
        </form>
    @elseif ($form->status === 'published')
        <p class="text-sm">{{ __('أوقف النموذج مؤقتًا لتعديل الحقول، ثم أعد نشره.') }}</p>
    @endif
</section>
@endsection
