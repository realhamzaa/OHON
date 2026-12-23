<dl class="divide-y text-sm">
@foreach (\App\Modules\Forms\BeneficiaryRegistration::FIELDS as $field => $label)
    @continue(!array_key_exists($field,$proposal))
    @php
        $old = $previous[$field] ?? null;
        $new = $proposal[$field];
        $format = static fn ($value) => match ($field) {
            'area_id' => $value ? $addresses->label($value,null) : null,
            'marital_status' => isset(\App\Support\Labels::MARITAL[$value]) ? __(\App\Support\Labels::MARITAL[$value]) : null,
            'gender' => $value ? __($value === 'male' ? 'ذكر' : 'أنثى') : null,
            default => $value,
        };
    @endphp
    <div class="grid gap-1 py-2 sm:grid-cols-3">
        <dt class="font-medium">{{ __($label) }}</dt>
        @if ($previous)
            <dd><span class="sr-only">{{ __('القيمة السابقة') }}</span><bdi>{{ $format($old) ?? '—' }}</bdi></dd>
        @endif
        <dd><span class="sr-only">{{ __('القيمة المقترحة') }}</span><bdi>{{ $format($new) ?? '—' }}</bdi>
            @if ($previous && $old !== $new)<x-badge>{{ __('تغيّر') }}</x-badge>@endif
        </dd>
    </div>
@endforeach
</dl>
@if (!empty($proposal['questions']))
    @php $forms = app(\App\Modules\Forms\FormsService::class); @endphp
    <h3 class="mt-4 font-semibold">{{ __('أسئلة إضافية') }}</h3>
    <dl class="divide-y text-sm">
        @foreach ($proposal['questions'] as $question)
            @php $answer = $forms->answer($question, $proposal['answers'][$question['key']] ?? null); @endphp
            <div class="grid gap-1 py-2 sm:grid-cols-2">
                <dt class="font-medium">{{ app()->isLocale('en') && $question['label_en'] ? $question['label_en'] : $question['label'] }}</dt>
                <dd class="break-words"><bdi>{{ $answer !== '' ? $answer : '—' }}</bdi></dd>
            </div>
        @endforeach
    </dl>
@endif

@if (!empty($proposal['children']))
    <h3 class="mt-4 font-semibold">{{ __('الأبناء المطلوب إضافتهم') }}</h3>
    <ol class="list-decimal divide-y ps-6">
        @foreach ($proposal['children'] as $child)
            <li class="py-2">
                <div class="font-medium"><bdi>{{ $child['name_ar'] ?? $child['name_en'] }}</bdi>
                    @if (!empty($child['name_ar']) && !empty($child['name_en'])) · <bdi>{{ $child['name_en'] }}</bdi>@endif
                </div>
                <div class="text-sm">
                    {{ \App\Modules\Beneficiaries\Services\FamilyRelationships::label($child['relationship']) }}
                    · {{ __('رقم الهوية') }} <bdi dir="ltr">{{ $child['national_id'] }}</bdi>
                    @if (!empty($child['date_of_birth'])) · {{ __('تاريخ الميلاد') }} <bdi dir="ltr">{{ $child['date_of_birth'] }}</bdi>@endif
                </div>
            </li>
        @endforeach
    </ol>
@endif
