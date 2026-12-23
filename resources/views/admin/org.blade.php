@extends('layouts.app')
@section('title', __('إعدادات المنظمة'))
@section('width', 'max-w-3xl')
@section('content')
<x-page-heading :title="__('إعدادات المنظمة')" />
<form class="card space-y-4" method="POST" action="{{ route('admin.organization.update') }}" enctype="multipart/form-data">
    @csrf @method('PUT')
    @if ($organization->logo_path)<img class="h-16 w-auto" src="{{ route('admin.organization.logo') }}" alt="{{ $organization->name }}">@endif
    <x-field name="name" :label="__('اسم المنظمة')" :value="$organization->name" required />
    <div class="grid gap-4 sm:grid-cols-2">
        <x-field name="contact_email" :label="__('البريد الإلكتروني')" type="email" dir="ltr" :value="$organization->contact_email" />
        <x-field name="contact_phone" :label="__('هاتف التواصل')" dir="ltr" :value="$organization->contact_phone" />
    </div>
    <label class="block">{{ __('معلومات المنظمة') }}<textarea name="information" class="mt-1 w-full" rows="5">{{ old('information', $organization->information) }}</textarea></label>
    <label class="block">{{ __('شعار المنظمة') }}<input class="mt-1 w-full" name="logo" type="file" accept="image/png,image/jpeg,image/webp"></label>
    <details>
        <summary class="cursor-pointer font-semibold">{{ __('بادئات الرموز') }}</summary>
        @error('reference_prefixes')<p class="text-red-700">{{ $message }}</p>@enderror
        @php $prefixes = json_decode($organization->reference_prefixes ?? '{}', true); @endphp
        <div class="mt-3 grid gap-3 sm:grid-cols-2">
            @foreach (\App\Modules\Core\Services\PublicReference::KINDS as $kind => [$default, $table, $column, $label])
                <x-field :name="'reference_prefixes['.$kind.']'" :id="'prefix-'.$kind" :label="__($label)"
                    :value="old('reference_prefixes.'.$kind, $prefixes[$kind] ?? null)" :placeholder="$default" dir="ltr" pattern="[A-Z][A-Z0-9]{0,9}" maxlength="10" />
                @error('reference_prefixes.'.$kind)<p class="text-red-700">{{ $message }}</p>@enderror
            @endforeach
        </div>
    </details>
    <button class="btn btn-primary">{{ __('حفظ') }}</button>
</form>
@endsection
