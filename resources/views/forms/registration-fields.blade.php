@php
    $schema = \App\Modules\Forms\BeneficiaryRegistration::schema($form);
    $required = app(\App\Modules\Beneficiaries\Services\IntakePolicy::class)->required($form->organization_id);
    $mandatory = static fn ($field) => in_array($field, $required, true);
    $visible = static fn ($field) => $mandatory($field) || !in_array($field, $schema['hidden'], true);
@endphp
<div class="grid gap-3 sm:grid-cols-2">
    @if ($visible('full_name_ar'))
        <x-field name="full_name_ar" :label="__('الاسم الرباعي بالعربية')" :value="$profile['full_name_ar'] ?? null" dir="rtl" maxlength="200" />
    @endif
    @if ($visible('full_name_en'))
        <x-field name="full_name_en" :label="__('الاسم الرباعي بالإنجليزية')" :value="$profile['full_name_en'] ?? null" dir="ltr" maxlength="200" />
    @endif
    @if ($visible('date_of_birth'))
        <x-field name="date_of_birth" :required="$mandatory('date_of_birth')" type="date" :date-shortcuts="false" :label="__('تاريخ الميلاد')" :value="$profile['date_of_birth'] ?? null" />
    @endif
    @if ($visible('gender'))
        <x-select name="gender" :label="__('الجنس')" :options="['male'=>__('ذكر'),'female'=>__('أنثى')]" :value="$profile['gender'] ?? null" :placeholder="__('اختر')" />
    @endif
    @if ($visible('marital_status'))
        <x-select name="marital_status" :required="$mandatory('marital_status')" :label="__('الحالة الاجتماعية')" :options="array_map('__',\App\Support\Labels::MARITAL)" :value="$profile['marital_status'] ?? null" :placeholder="__('اختر')" />
    @endif
    @if ($visible('phone'))
        <x-field name="phone" :required="$mandatory('phone')" type="tel" :label="__('رقم الجوال')" :value="$profile['phone'] ?? null"
            dir="ltr" inputmode="numeric" maxlength="10" placeholder="05XXXXXXXX"
            :pattern="\App\Modules\Beneficiaries\Services\IntakePolicy::PHONE_PATTERN"
            :title="__(\App\Modules\Beneficiaries\Services\IntakePolicy::PHONE_MESSAGE)" />
    @endif
</div>
@if ($visible('area_id'))
    <x-address-fields :nodes="$nodes" :path="$path" uid="registration-address" :line-required="$mandatory('address_line')" :line="$profile['address_line'] ?? null" :with-line="$visible('address_line')" />
@elseif ($visible('address_line'))
    <x-field name="address_line" :required="$mandatory('address_line')" :label="__('العنوان التفصيلي')" :value="$profile['address_line'] ?? null" maxlength="500" />
@endif
@if ($visible('household_size') || $visible('spouse_national_id'))
<fieldset class="grid gap-3 rounded-lg border p-3 sm:grid-cols-2">
    <legend class="px-1">{{ __('بيانات الأسرة للمراجعة') }}</legend>
    @if ($visible('household_size'))
        <x-field name="household_size" type="number" :label="__('عدد أفراد الأسرة')" :value="$profile['household_size'] ?? null" min="1" max="100" />
    @endif
    @if ($visible('spouse_national_id'))
        <x-field name="spouse_national_id" :label="__('رقم هوية الزوج أو الزوجة عند الزواج')" :value="$profile['spouse_national_id'] ?? null" dir="ltr" inputmode="numeric"
            :maxlength="\App\Modules\Beneficiaries\Services\IntakePolicy::IDENTITY_DIGITS"
            :pattern="\App\Modules\Beneficiaries\Services\IntakePolicy::IDENTITY_PATTERN" />
    @endif
</fieldset>
@endif
@if ($visible('children'))
    @php $childRows = session()->hasOldInput() ? old('children', []) : ($profile['children'] ?? []); @endphp
    <fieldset class="space-y-3 rounded-lg border p-3" data-registration-children
        data-max="{{ \App\Modules\Forms\RegistrationChildren::MAX }}">
        <legend class="px-1">{{ __('الأبناء') }}</legend>
        <p class="text-sm">{{ __('أضف الأبناء الذين يعيشون معك. تُراجع بياناتهم قبل إضافتهم كأعضاء في الأسرة.') }}</p>
        <div class="space-y-3" data-child-rows>
            @foreach (array_slice((array) $childRows, 0, \App\Modules\Forms\RegistrationChildren::MAX) as $index => $child)
                @include('forms.registration-child', ['index' => $index, 'child' => (array) $child])
            @endforeach
        </div>
        <template data-child-template>
            @include('forms.registration-child', ['index' => 'INDEX', 'child' => []])
        </template>
        <button type="button" class="btn btn-light" data-add-child>{{ __('إضافة ابن أو ابنة') }}</button>
    </fieldset>
@endif
@if ($schema['questions'])
    <fieldset class="space-y-3 rounded-lg border p-3">
        <legend class="px-1">{{ __('أسئلة إضافية') }}</legend>
        @include('forms.questions', ['fields' => $schema['questions'], 'answers' => $profile['answers'] ?? []])
    </fieldset>
@endif
