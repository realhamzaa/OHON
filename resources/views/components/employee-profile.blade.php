@props(['organization','person'=>null,'uid'=>'employee','withName'=>false,'photoUrl'=>null])
@php
    $geography=app(\App\Modules\Geo\Services\AddressService::class);
@endphp
<div class="grid gap-3 sm:grid-cols-2">
    @if ($withName)<x-field name="name" :id="$uid.'-name'" :label="__('الاسم الكامل')" :value="$person?->name" required />@endif
    <x-field name="national_id" :id="$uid.'-identity'" :label="__('رقم الهوية')" :value="$person?->national_id" dir="ltr" required />
    <x-field name="mobile" :id="$uid.'-mobile'" :label="__('رقم الجوال')" :value="$person?->mobile" dir="ltr" required />
    <x-field name="date_of_birth" :id="$uid.'-birth'" type="date" :label="__('تاريخ الميلاد')" :value="$person?->date_of_birth" required />
    <x-select name="gender" :label="__('الجنس')" :value="$person?->gender" :options="['male'=>__('ذكر'),'female'=>__('أنثى')]" required :placeholder="__('اختر')" />
</div>
<x-address-fields :nodes="$geography->tree($organization)" :path="$geography->path($organization,$person?->area_id)" :uid="$uid" :with-line="false" required />
@if ($photoUrl)<img src="{{ $photoUrl }}" alt="{{ __('صورة الموظف') }}" class="size-16 rounded-full object-cover" loading="lazy">@endif
<label class="block text-sm font-medium" for="{{ $uid }}-photo">{{ __('صورة الموظف (اختيارية)') }}</label>
<input type="file" id="{{ $uid }}-photo" name="photo" accept="image/jpeg,image/png,image/webp" class="block w-full text-sm">
<x-field name="address_line" :id="$uid.'-address'" :label="__('العنوان التفصيلي')" :value="$person?->address_line" required />
