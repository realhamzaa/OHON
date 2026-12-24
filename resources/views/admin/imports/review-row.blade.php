@php
    $fields = \App\Modules\Imports\Services\WorkbookRepair::EDITABLE;
    $label = static fn ($field) => __(\App\Modules\Imports\Services\FamilyWorkbook::LABELS[$field][app()->isLocale('en') ? 0 : 1]
        ?? \App\Support\Labels::get(\App\Support\Labels::FIELDS, $field));
    $fixes = $data['repairs'] ?? [];
    $issues = $data['issues'] ?? [];
    $editable = $b->status === 'preview' && isset($data['source']);
    $actionUrl = route('admin.imports.review', $b->id);
@endphp
@if ($canView && !in_array($r->status, ['exists_diff','exists_same'], true) && ($data['identity_status'] ?? null) === 'existing')
    <p>{{ __('رقم الهوية موجود في سجل المستفيدين.') }}</p>
@endif
@foreach ($fixes as $field => $fix)
    <p class="text-emerald-900">{{ $label($field) }} · <bdi class="whitespace-pre-wrap">{{ $fix['original'] }}</bdi>
        → <bdi>{{ $fix['proposed'] }}</bdi> · {{ __($fix['reason']) }}</p>
@endforeach
@foreach ($issues as $field => $issue)
    <p class="text-amber-900">{{ $label($field) }} · <bdi>{{ $issue['original'] ?: '—' }}</bdi> · {{ __($issue['reason']) }}</p>
    @if ($editable && !empty($issue['options']))
        <form method="POST" action="{{ $actionUrl }}" class="my-1 flex flex-wrap gap-1">
            @csrf
            <input type="hidden" name="row" value="{{ $r->id }}">
            <input type="hidden" name="action" value="choose_date">
            @foreach ($issue['options'] as $option)
                <button class="btn btn-light btn-sm" name="value" value="{{ $option }}">{{ __('اعتماد') }} <bdi>{{ $option }}</bdi></button>
            @endforeach
        </form>
    @endif
@endforeach
@if (!empty($data['matches']))
    <details class="my-2">
        <summary>{{ __('مقارنة السجلات المتشابهة') }}</summary>
        @foreach ($data['matches'] as $match)
            @php $candidate = $candidates->get($match['id']); @endphp
            @if ($match['level'] === 'name_only')
                <p>{{ __('يوجد تشابه في الاسم بين هويتين مختلفتين.') }}</p>
            @elseif ($candidate)
                <div class="my-2 rounded border p-2">
                    <p class="font-medium">{{ $match['level'] === 'high' ? __('قرائن متعارضة') : __('مطابقة محتملة') }}</p>
                    <div class="grid gap-1 sm:grid-cols-2">
                        <div>{{ __('بيانات Excel') }} · <bdi>{{ $r->national_id }}</bdi>
                            <div><bdi>{{ ($data['full_name'] ?: $data['full_name_ar']) ?: $data['full_name_en'] }}</bdi></div>
                            <div><bdi>{{ $data['date_of_birth'] ?: '—' }}</bdi> · <bdi>{{ $data['phone'] ?: '—' }}</bdi></div>
                        </div>
                        <div>{{ __('السجل الحالي') }} · <bdi>{{ $candidate->national_id }}</bdi>
                            <div><bdi>{{ $candidate->displayName() }}</bdi></div>
                            <div><bdi>{{ $candidate->date_of_birth?->toDateString() ?? '—' }}</bdi> · <bdi>{{ $candidate->phone ?: '—' }}</bdi></div>
                        </div>
                    </div>
                    <p class="text-sm">{{ __('تشابه الاسم مع اختلاف الهوية') }}
                        @foreach (['birth'=>'تاريخ الميلاد مطابق','phone'=>'رقم الجوال مطابق','gender'=>'الجنس مطابق',
                            'family'=>'صلة أسرية مطابقة','birth_conflict'=>'تاريخ الميلاد مختلف','gender_conflict'=>'الجنس مختلف','family_conflict'=>'صلة أسرية مختلفة'] as $key => $reason)
                            @if (!empty($match[$key])) · {{ __($reason) }}@endif
                        @endforeach
                    </p>
                </div>
            @endif
        @endforeach
        @if ($editable && $canDecide && $r->status === 'review_match')
            <form method="POST" action="{{ $actionUrl }}" class="my-2 space-y-1">
                @csrf<input type="hidden" name="row" value="{{ $r->id }}">
                <x-field :id="'match-reason-'.$r->id" name="reason" :label="__('سبب اعتماد السجل كمستفيد مختلف')" maxlength="500" required />
                <button class="btn btn-light btn-sm" name="action" value="distinct">{{ __('اعتماد كمستفيد مختلف') }}</button>
            </form>
        @endif
    </details>
@endif
@if ($editable)
    <details class="my-2">
        <summary>{{ __('تعديل خلية أو تجاهل الصف') }}</summary>
        <form method="POST" action="{{ $actionUrl }}" class="my-2 space-y-1">
            @csrf<input type="hidden" name="row" value="{{ $r->id }}">
            <label class="block">{{ __('الحقل') }} <select name="field" required>
                @foreach ($fields as $field)
                    <option value="{{ $field }}">{{ $label($field) }}</option>
                @endforeach
            </select></label>
            <x-field :id="'repair-value-'.$r->id" name="value" :label="__('القيمة الجديدة')" maxlength="500" />
            <button class="btn btn-light btn-sm" name="action" value="edit">{{ __('حفظ التعديل وإعادة الفحص') }}</button>
        </form>
        <form method="POST" action="{{ $actionUrl }}">
            @csrf<input type="hidden" name="row" value="{{ $r->id }}">
            <button class="btn btn-light btn-sm" name="action" value="{{ $r->status === 'ignored' ? 'restore' : 'skip' }}">
                {{ $r->status === 'ignored' ? __('استعادة الصف') : __('تجاهل الصف') }}</button>
        </form>
        @if (isset($issues['full_name']) && filled($issues['full_name']['original']))
            <form method="POST" action="{{ $actionUrl }}" class="my-2 space-y-1">
                @csrf<input type="hidden" name="row" value="{{ $r->id }}">
                <x-field :id="'name-reason-'.$r->id" name="reason" :label="__('سبب اعتماد الاسم كما هو')" maxlength="500" required />
                <button class="btn btn-light btn-sm" name="action" value="short_name">{{ __('اعتماد الاسم كما هو') }}</button>
            </form>
        @endif
    </details>
@endif
