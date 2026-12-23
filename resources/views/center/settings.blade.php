@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('إعدادات المركز'))
@section('width', 'max-w-2xl')
@section('content')
<x-page-heading :title="__('إعدادات المركز')" :description="$center->name" />
<form method="POST" action="{{ route('center.settings.save') }}" class="space-y-2 card">
    @csrf @method('PUT')
    <x-field name="phone" label="{{ \App\Support\LocalizedText::display('الهاتف') }}" dir="ltr" :value="old('phone', $center->phone)" />
    <x-field name="address" label="{{ \App\Support\LocalizedText::display('العنوان') }}" :value="old('address', $center->address)" />
    <x-field name="operating_hours" label="{{ \App\Support\LocalizedText::display('ساعات العمل') }}" :value="old('operating_hours', $center->operating_hours)" />
    <label class="block text-sm font-semibold">{{ \App\Support\LocalizedText::display('ملاحظات') }}
        <textarea name="notes" rows="4" class="mt-1 w-full rounded border border-slate-300 p-2">{{ old('notes', $center->notes) }}</textarea>
    </label>
    <p class="text-xs text-slate-500">{{ \App\Support\LocalizedText::display('اسم المركز ورمزه وتفعيله يغيّرها مدير المنظمة.') }}</p>
    <button class="btn btn-primary">{{ \App\Support\LocalizedText::display('حفظ') }}</button>
</form>
@endsection
