<label class="block space-y-1">
    <span>{{ __('التسليم قبل الموعد') }}</span>
    <select name="early_delivery" class="w-full">
        <option value="warn" @selected(old('early_delivery', $c->earlyDeliveryPolicy()) === 'warn')>{{ __('تنبيه الموظف والسماح بالتسليم') }}</option>
        <option value="block" @selected(old('early_delivery', $c->earlyDeliveryPolicy()) === 'block')>{{ __('منع التسليم حتى يوم الموعد') }}</option>
    </select>
</label>
