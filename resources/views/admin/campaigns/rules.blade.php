<details class="group rounded-lg border p-3" data-rules-builder @if (filled(old('rule_tree')) || filled(old('explain_national_id')) || $errors->hasAny(['rule_tree', 'explain_national_id'])) open @endif>
    <summary class="flex items-center justify-between gap-2 font-semibold">
        {{ __('شروط الاستحقاق المتقدمة') }}
        <span aria-hidden="true" class="group-open:hidden">+</span>
        <span aria-hidden="true" class="hidden group-open:inline">−</span>
    </summary>
    <p class="my-2 text-sm">{{ __('أضف شروطًا واجمعها باستخدام «كل الشروط» أو «أي شرط».') }}</p>
    <input type="hidden" name="rule_tree" value="{{ old('rule_tree') }}" data-rules-value>
    <div data-rules-root class="mt-2"></div>
    <x-field name="explain_national_id" :label="__('فحص مستفيد برقم الهوية (اختياري)')" dir="ltr" maxlength="30" />
    <button type="submit" formaction="{{ route('admin.campaigns.eligibility',$c) }}" formnovalidate class="btn btn-light mt-2">{{ __('معاينة المطابقين') }}</button>
    @error('rule_tree')<p class="text-red-700">{{ $message }}</p>@enderror
    <template data-rule-group>
        <fieldset class="my-2 rounded border p-3" data-group>
            <div class="flex flex-wrap gap-2">
                <select aria-label="{{ __('دمج الشروط') }}" data-match>
                    <option value="all">{{ __('كل الشروط') }}</option>
                    <option value="any">{{ __('أي شرط') }}</option>
                </select>
                <button type="button" class="btn btn-light btn-sm" data-add-rule>{{ __('إضافة شرط') }}</button>
                <button type="button" class="btn btn-light btn-sm" data-add-group>{{ __('إضافة مجموعة') }}</button>
                <button type="button" class="btn btn-light btn-sm" data-remove>{{ __('إزالة') }}</button>
            </div>
            <div data-children></div>
        </fieldset>
    </template>
    <template data-rule-leaf>
        <div data-leaf class="my-2 grid gap-2 border-b pb-2 sm:grid-cols-3">
            <label>{{ __('الحقل') }}<select data-field class="block w-full">
                @foreach (\App\Modules\Campaigns\Services\EligibilityRules::FIELDS as $key=>$name)
                    <option value="{{ $key }}">{{ __($name) }}</option>
                @endforeach
            </select></label>
            <label>{{ __('المقارنة') }}<select data-op class="block w-full">
                <option value="eq">{{ __('يساوي') }}</option><option value="ne">{{ __('لا يساوي') }}</option>
                <option value="gte">{{ __('على الأقل') }}</option><option value="lte">{{ __('على الأكثر') }}</option>
            </select></label>
            <label>{{ __('القيمة') }}<span data-value-host class="block"></span></label>
            <label data-window-label hidden>{{ __('الفترة بالأيام') }}<input type="number" min="1" max="36500" data-window class="block w-full"></label>
            <label data-aid-label hidden>{{ __('نوع المساعدة') }}<select data-aid class="block w-full"><option value="">{{ __('الكل') }}</option>
                @foreach ($allTypes as $type)<option value="{{ $type->id }}">{{ $type->displayName() }}</option>@endforeach
            </select></label>
            <label data-campaign-label hidden>{{ __('الحملة') }}<select data-campaign class="block w-full"><option value="">{{ __('الكل') }}</option>
                @foreach ($availableCampaigns as $campaign)<option value="{{ $campaign->id }}">{{ $campaign->name }}</option>@endforeach
            </select></label>
            <button type="button" class="btn btn-light btn-sm justify-self-start" data-remove>{{ __('إزالة') }}</button>
        </div>
    </template>
    <template data-options="gender"><option value="female">{{ __('أنثى') }}</option><option value="male">{{ __('ذكر') }}</option></template>
    <template data-options="marital">@foreach (\App\Support\Labels::MARITAL as $value=>$name)<option value="{{ $value }}">{{ __($name) }}</option>@endforeach</template>
    <template data-options="bool"><option value="1">{{ __('نعم') }}</option><option value="0">{{ __('لا') }}</option></template>
    <template data-options="area">@foreach ($areas as $area)<option value="{{ $area->id }}">{{ $area->displayName() }}</option>@endforeach</template>
    <template data-options="previous_type">@foreach ($allTypes as $type)<option value="{{ $type->id }}">{{ $type->displayName() }}</option>@endforeach</template>
    <template data-options="previous_campaign">@foreach ($availableCampaigns as $campaign)<option value="{{ $campaign->id }}">{{ $campaign->name }}</option>@endforeach</template>
</details>
