@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('تسجيل أسرة'))
@section('width', 'max-w-4xl')
@section('content')
<div class="registry-intro">
    <h1>{{ \App\Support\LocalizedText::display('تسجيل أسرة') }}</h1>
    <p>{{ __('حدّد عنوان الأسرة وربّها، ثم أضف أفرادها. استحقاق الأعضاء يُحسب ضمن الأسرة.') }}</p>
</div>
<form method="POST" action="{{ route('admin.households.register') }}" data-household-registration data-search="{{ route('admin.households.people') }}">
    @csrf
    <script type="application/json" data-initial>{!! json_encode(['members' => old('members', []), 'head' => old('head'), 'errors' => $errors->any()], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) !!}</script>
    <noscript><p role="alert">{{ \App\Support\LocalizedText::display('فعّل') }} JavaScript {{ \App\Support\LocalizedText::display('لإضافة أفراد الأسرة ومراجعتهم قبل الحفظ.') }}</p></noscript>
    <ol class="registry-steps" aria-label="{{ \App\Support\LocalizedText::display('خطوات التسجيل') }}">
        <li><button type="button" data-step="0" aria-current="step">{{ \App\Support\LocalizedText::display('١. البيانات والعنوان') }}</button></li>
        <li><button type="button" data-step="1">{{ \App\Support\LocalizedText::display('٢. رب الأسرة والأفراد') }}</button></li>
        <li><button type="button" data-step="2">{{ \App\Support\LocalizedText::display('٣. المراجعة والحفظ') }}</button></li>
    </ol>
    <div class="card space-y-4" data-panel>
        <h2 tabindex="-1">{{ \App\Support\LocalizedText::display('البيانات والعنوان') }}</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            <x-field name="name" label="{{ \App\Support\LocalizedText::display('اسم الأسرة') }}" maxlength="200" />
            <x-field name="phone" label="{{ \App\Support\LocalizedText::display('هاتف التواصل') }}" type="tel" maxlength="30" dir="ltr" />
            <label>{{ \App\Support\LocalizedText::display('المنطقة الحالية') }}
                <select name="area_id" class="mt-1 w-full" required>
                    <option value="">{{ \App\Support\LocalizedText::display('اختر المنطقة') }}</option>
                    @foreach ($areas as $area)
                        <option value="{{ $area->id }}" @selected(old('area_id') === $area->id)>{{ $area->displayName() }} · {{ (['governorate' => \App\Support\LocalizedText::display('محافظة'), 'city' => \App\Support\LocalizedText::display('مدينة'), 'neighborhood' => \App\Support\LocalizedText::display('حي'), 'camp' => \App\Support\LocalizedText::display('مخيم'), 'community' => \App\Support\LocalizedText::display('تجمّع')][$area->level] ?? \App\Support\LocalizedText::display('منطقة')) }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        <x-field name="address_line" label="{{ \App\Support\LocalizedText::display('وصف العنوان أو أقرب معلم') }}" maxlength="500" />
        <button type="button" class="btn btn-primary" data-step="1">{{ \App\Support\LocalizedText::display('إضافة الأفراد') }}</button>
    </div>
    <div class="card space-y-4" data-panel hidden>
        <h2 tabindex="-1">{{ \App\Support\LocalizedText::display('رب الأسرة والأفراد') }}</h2>
        <p class="text-sm text-slate-600">{{ \App\Support\LocalizedText::display('اختر رب الأسرة من القائمة. يرث الأفراد عنوان الأسرة ما لم يكن للمستفيد عنوان خاص.') }}</p>
        <div class="flex flex-wrap items-end gap-2">
            <label class="min-w-48 flex-1">{{ \App\Support\LocalizedText::display('البحث عن مستفيد') }}
                <input type="search" data-lookup class="mt-1 w-full" placeholder="{{ \App\Support\LocalizedText::display('رقم الهوية أو الاسم أو الرقم الداخلي') }}">
            </label>
            <button type="button" class="btn btn-light" data-search-button>{{ \App\Support\LocalizedText::display('بحث') }}</button>
            @if ($canCreate)<button type="button" class="btn btn-light" data-new>{{ __('إضافة فرد') }}</button>@endif
        </div>
        <p aria-live="polite" data-search-status class="text-sm"></p>
        <ul data-results class="divide-y divide-slate-200"></ul>
        <p aria-live="polite" data-member-count class="text-sm font-semibold"></p>
        <div data-members class="space-y-3"></div>
        <p role="alert" data-people-error class="text-sm text-red-700"></p>
        <div class="flex gap-2">
            <button type="button" class="btn btn-light" data-step="0">{{ \App\Support\LocalizedText::display('رجوع') }}</button>
            <button type="button" class="btn btn-primary" data-step="2">{{ \App\Support\LocalizedText::display('مراجعة الأسرة') }}</button>
        </div>
    </div>
    <div class="card space-y-4" data-panel hidden>
        <h2 tabindex="-1">{{ \App\Support\LocalizedText::display('المراجعة والحفظ') }}</h2>
        <dl data-summary class="grid gap-3 sm:grid-cols-2"></dl>
        <ul data-review class="list-disc space-y-1 ps-5"></ul>
        <div class="flex gap-2">
            <button type="button" class="btn btn-light" data-step="1">{{ \App\Support\LocalizedText::display('تعديل الأفراد') }}</button>
            <button class="btn btn-primary" type="submit">{{ \App\Support\LocalizedText::display('حفظ الأسرة وأفرادها') }}</button>
        </div>
    </div>
    <template data-member-template>
        <fieldset class="space-y-3 rounded-lg border border-slate-300 p-3">
            <legend class="px-1 font-semibold" data-person-name></legend>
            <input type="hidden" data-field="kind">
            <input type="hidden" data-field="id">
            <input type="hidden" data-field="label">
            <div data-new-fields class="grid gap-3 sm:grid-cols-3">
                <label>{{ \App\Support\LocalizedText::display('الاسم بالعربية') }}<input class="mt-1 w-full" data-field="full_name_ar" dir="rtl" maxlength="200"></label>
                <label>{{ \App\Support\LocalizedText::display('الاسم بالإنجليزية') }}<input class="mt-1 w-full" data-field="full_name_en" dir="ltr" maxlength="200"></label>
                <label>{{ \App\Support\LocalizedText::display('رقم الهوية') }}<input class="mt-1 w-full" data-field="national_id" dir="ltr" maxlength="30"></label>
                <label>{{ \App\Support\LocalizedText::display('الهاتف') }}<input type="tel" class="mt-1 w-full" data-field="phone" dir="ltr" maxlength="30"></label>
            </div>
            <details data-override class="rounded border border-slate-200 p-2">
                <summary class="cursor-pointer text-sm font-medium">{{ \App\Support\LocalizedText::display('عنوان خاص لهذا الفرد') }}</summary>
                <div class="mt-3 grid gap-2 sm:grid-cols-2">
                    <label>{{ \App\Support\LocalizedText::display('المنطقة') }}
                        <select data-field="override_area_id" class="block w-full">
                            <option value="">{{ \App\Support\LocalizedText::display('يرث عنوان الأسرة عند ترك الحقلين فارغين') }}</option>
                            @foreach ($areas as $area)<option value="{{ $area->id }}">{{ $area->displayName() }}</option>@endforeach
                        </select>
                    </label>
                    <label>{{ \App\Support\LocalizedText::display('وصف العنوان الخاص') }}<input data-field="override_address_line" class="block w-full" maxlength="500"></label>
                </div>
            </details>
            <div class="flex flex-wrap items-end gap-3">
                <label>{{ \App\Support\LocalizedText::display('صلة القرابة') }}<select class="mt-1 block" data-field="relationship"><option value="">{{ __('اختر') }}</option>
                    @foreach (\App\Modules\Beneficiaries\Services\FamilyRelationships::options() as $value => $label)
                        @if ($value !== 'head')<option value="{{ $value }}">{{ $label }}</option>@endif
                    @endforeach
                </select></label>
                <label class="flex items-center gap-2"><input type="radio" name="head"> {{ \App\Support\LocalizedText::display('رب الأسرة') }}</label>
                <button type="button" class="btn btn-light btn-sm ms-auto" data-remove>{{ \App\Support\LocalizedText::display('إزالة') }}</button>
            </div>
        </fieldset>
    </template>
</form>
@endsection
