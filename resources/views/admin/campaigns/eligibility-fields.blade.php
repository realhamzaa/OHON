@php
    $selectedAreas = array_fill_keys((array) old('area_ids', []), true);
    $areaBranches = $areas->groupBy('parent_id');
    $areaIndex = $areas->keyBy('id');
    $openAreaGroups = [];
    foreach (array_keys($selectedAreas) as $selectedArea) {
        for ($id = $areaIndex->get($selectedArea)?->parent_id; $id && !isset($openAreaGroups[$id]); $id = $areaIndex->get($id)?->parent_id) {
            $openAreaGroups[$id] = true;
        }
    }
    $showEligibility = $selectedAreas !== [] || filled(old('min_household_size')) || filled(old('max_household_size'))
        || old('requires_household') || filled(old('rule_tree')) || filled(old('explain_national_id'))
        || $errors->hasAny(['area_ids', 'area_ids.*', 'min_household_size', 'max_household_size', 'rule_tree', 'explain_national_id']);
@endphp

<x-action-drawer :label="__('شروط الأهلية (اختياري)')" :open="$showEligibility">
    <div class="space-y-4">
        <div class="grid gap-4 md:grid-cols-2">
            <details class="group/areas self-start rounded-lg border p-3" open>
                <summary class="flex items-center justify-between gap-2 font-semibold">
                    {{ __('المناطق المستهدفة') }}
                    <span aria-hidden="true" class="group-open/areas:hidden">+</span>
                    <span aria-hidden="true" class="hidden group-open/areas:inline">−</span>
                </summary>
                <p class="my-2 text-sm">{{ __('يشمل اختيار المنطقة فروعها. اترك الخيارات فارغة للسماح بكل المناطق.') }}</p>
                @if ($areaBranches->get('')?->isNotEmpty())
                    <div class="max-h-64 overflow-y-auto">
                        @include('admin.campaigns.area-choices', ['parent' => ''])
                    </div>
                @else
                    <p class="text-sm">{{ __('لا توجد مناطق مطابقة.') }}</p>
                @endif
                @foreach (array_merge($errors->get('area_ids'), ...array_values($errors->get('area_ids.*'))) as $message)
                    <p class="text-sm text-red-700">{{ $message }}</p>
                @endforeach
            </details>

            <fieldset class="space-y-3 rounded-lg border p-3">
                <legend class="px-1 font-semibold">{{ __('حجم الأسرة') }}</legend>
                <div class="grid gap-3 sm:grid-cols-2">
                    <x-field name="min_household_size" :label="__('أقل حجم أسرة')" type="number" min="1" />
                    <x-field name="max_household_size" :label="__('أكبر حجم أسرة')" type="number" min="1" />
                </div>
                <label class="flex cursor-pointer items-center gap-2 py-1">
                    <input type="checkbox" name="requires_household" value="1" @checked(old('requires_household'))>
                    <span>{{ __('يجب أن يكون ضمن أسرة') }}</span>
                </label>
            </fieldset>
        </div>

        @include('admin.campaigns.rules')
    </div>
</x-action-drawer>
