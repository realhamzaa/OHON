<section class="card space-y-4">
    <div class="panel-heading">
        <h2>{{ __('الأسرة والقرابة') }}</h2>
        @if ($membership?->household)
            <a href="{{ route('admin.households.show', $membership->household) }}">{{ __('عرض الأسرة') }}</a>
        @endif
    </div>
    <p>{{ __('الحالة الاجتماعية') }} · {{ __(\App\Support\Labels::MARITAL[$b->marital_status] ?? 'غير محدد') }}</p>
    @if ($membership?->household)
        <p>{{ __('رب الأسرة') }} · <bdi>{{ $familyHead?->beneficiary?->displayName() ?? '—' }}</bdi></p>
        <p>{{ __('عدد الأفراد') }} · {{ $familyCount }}</p>
        @if ($familyAddress)
            <p>{{ __('عنوان الأسرة') }} · {{ $familyAddress->area?->displayName() }} {{ $familyAddress->address_line }}</p>
        @endif
        <ul class="panel-list">
            @foreach ($familyMembers as $member)
                <li><a href="{{ route('admin.beneficiaries.show', $member->beneficiary_id) }}"><bdi>{{ $member->beneficiary?->displayName() }}</bdi></a>
                    <small>{{ $member->is_head ? __('رب الأسرة') : ($member->relationship ?: '—') }}</small></li>
            @endforeach
            @foreach ($familyResidents as $resident)
                <li><bdi>{{ $resident->displayName() }}</bdi>
                    <small>{{ \App\Modules\Beneficiaries\Services\FamilyRelationships::label($resident->relationship) }} · {{ __('عضو أسرة') }}</small></li>
            @endforeach
        </ul>
        {{ $familyMembers->links() }}
        {{ $familyResidents->links() }}
    @else
        <p class="text-sm text-slate-600">{{ __('بدون أسرة') }}</p>
    @endif
    @if ($canManageFamily)
        <div class="flex flex-wrap gap-2">
            @if (!$membership?->household || $b->marital_status === 'married')
                <form method="POST" action="{{ route('admin.family.create', $b) }}" @if ($membership?->household) data-confirm="{{ __('إنشاء أسرة مستقلة؟') }}" @endif>
                    @csrf
                    <button class="btn btn-primary">{{ $membership?->household ? __('إنشاء أسرة مستقلة') : __('إنشاء أسرة') }}</button>
                </form>
            @endif
        </div>
        @if ($membership?->household)
            <x-action-drawer :label="__('إضافة فرد إلى الأسرة')" :open="$errors->hasAny(['name', 'national_id', 'relationship', 'phone', 'date_of_birth', 'gender'])">
                <form method="POST" action="{{ route('admin.family.member', $b) }}" class="space-y-3">
                    @csrf
                    <x-family-member-fields />
                    <button class="btn btn-light">{{ __('إضافة') }}</button>
                </form>
            </x-action-drawer>
        @endif
    @endif
    <dl class="grid grid-cols-2 gap-2">
        @foreach (['father' => 'الأب', 'mother' => 'الأم', 'spouse' => 'الزوج أو الزوجة'] as $kind => $label)
            <dt>{{ __($label) }}</dt>
            <dd>@if (isset($relatives[$kind]))<a class="underline" href="{{ route('admin.beneficiaries.show', $relatives[$kind]->id) }}"><bdi>{{ $relatives[$kind]->full_name }}</bdi></a>@else — @endif</dd>
        @endforeach
    </dl>
    @if ($children->count())
        <h3 class="font-semibold">{{ __('الأبناء') }}</h3>
        <ul class="panel-list">@foreach ($children as $child)<li><a class="underline" href="{{ route('admin.beneficiaries.show', $child->id) }}"><bdi>{{ $child->full_name }}</bdi></a></li>@endforeach</ul>
        {{ $children->links() }}
    @endif
    @if ($canManageFamily)
        <x-action-drawer :label="__('ربط قريب برقم الهوية')" :open="$errors->has('relative_id')">
            <form method="POST" action="{{ route('admin.family.kinship', $b) }}" class="space-y-3">
                @csrf
                <x-select name="kind" :label="__('صلة القرابة')" :options="['father' => __('الأب'), 'mother' => __('الأم'), 'spouse' => __('الزوج أو الزوجة'), 'child_father' => __('ابن أو ابنة لهذا الأب'), 'child_mother' => __('ابن أو ابنة لهذه الأم')]" required />
                <x-field name="national_id" :label="__('رقم هوية القريب')" dir="ltr" maxlength="30" required />
                <button class="btn btn-light">{{ __('حفظ') }}</button>
            </form>
        </x-action-drawer>
    @endif
</section>
