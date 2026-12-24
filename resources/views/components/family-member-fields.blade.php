<div class="grid gap-3 sm:grid-cols-3">
    <x-field name="name" :label="__('الاسم الكامل')" maxlength="200" />
    <x-field name="national_id" :label="__('رقم الهوية')" dir="ltr" required />
    <x-select name="relationship" :label="__('صلة القرابة')" :options="\App\Modules\Beneficiaries\Services\FamilyRelationships::options()" required :placeholder="__('اختر')" />
</div>
<details class="rounded border p-3" @if ($errors->hasAny(['phone', 'date_of_birth', 'gender'])) open @endif>
    <summary>{{ __('بيانات إضافية (اختياري)') }}</summary>
    <div class="mt-3 grid gap-3 sm:grid-cols-2">
        <x-field name="phone" :label="__('الهاتف')" dir="ltr" />
        <x-field name="date_of_birth" type="date" :label="__('تاريخ الميلاد')" />
        <x-select name="gender" :label="__('الجنس')" :options="['male'=>__('ذكر'),'female'=>__('أنثى')]" :placeholder="__('اختر')" />
    </div>
</details>
