@php
    $key = 'children.'.$index.'.';
    $prefix = 'children['.$index.']';
    $value = static fn ($field) => is_string($child[$field] ?? null) ? $child[$field] : '';
@endphp
<div class="grid gap-3 rounded-lg border p-3 sm:grid-cols-2" data-child-row>
    @foreach ([
        'national_id' => ['رقم الهوية', 'text', 'ltr', \App\Modules\Beneficiaries\Services\IntakePolicy::IDENTITY_DIGITS],
        'name_ar' => ['الاسم الرباعي بالعربية', 'text', 'rtl', 200],
        'name_en' => ['الاسم الرباعي بالإنجليزية', 'text', 'ltr', 200],
        'date_of_birth' => ['تاريخ الميلاد', 'date', 'ltr', 10],
    ] as $field => [$label, $type, $dir, $max])
        @php $fieldRequired = $field === 'national_id' || ($field === 'date_of_birth' && $mandatory('date_of_birth')); @endphp
        <label class="block">
            {{ __($label) }}@if ($fieldRequired) <span class="text-red-700">*</span>@endif
            <input name="{{ $prefix }}[{{ $field }}]" class="mt-1 block w-full" type="{{ $type }}"
                dir="{{ $dir }}" maxlength="{{ $max }}" value="{{ $value($field) }}"
                @if ($field === 'national_id') inputmode="numeric" pattern="{{ \App\Modules\Beneficiaries\Services\IntakePolicy::IDENTITY_PATTERN }}" @endif
                @required($fieldRequired)>
            @error($key.$field)<span class="text-sm text-red-700">{{ $message }}</span>@enderror
        </label>
    @endforeach
    <label class="block">
        {{ __('صلة القرابة') }} <span class="text-red-700">*</span>
        <select name="{{ $prefix }}[relationship]" class="mt-1 block w-full" required>
            <option value="">{{ __('اختر') }}</option>
            @foreach (['son','daughter'] as $relationship)
                <option value="{{ $relationship }}" @selected($value('relationship') === $relationship)>{{ \App\Modules\Beneficiaries\Services\FamilyRelationships::label($relationship) }}</option>
            @endforeach
        </select>
        @error($key.'relationship')<span class="text-sm text-red-700">{{ $message }}</span>@enderror
    </label>
    <div class="self-end">
        <button type="button" class="btn btn-light btn-sm" data-remove-child>{{ __('إزالة') }}</button>
    </div>
</div>
