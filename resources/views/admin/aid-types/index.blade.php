@extends('layouts.app')
@section('title', __('أنواع المساعدة'))
@section('content')
<x-page-heading :title="__('أنواع المساعدة')" />
<div class="module-split">
    <div class="space-y-3">
        <form class="card flex flex-wrap items-end gap-3" method="GET" action="{{ route('admin.aid-types.index') }}">
            <x-field name="q" :label="__('بحث')" :value="$term" />
            <x-select name="status" :label="__('الحالة')" :value="$status" :options="['active'=>__('فعّال'), 'inactive'=>__('غير نشط')]" :placeholder="__('الكل')" />
            <button class="btn btn-light">{{ __('بحث') }}</button>
        </form>
        <div class="data-panel">
            <table class="w-full text-start">
                <thead><tr><th>{{ __('اسم نوع المساعدة') }}</th><th>{{ __('التصنيف') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('الرمز') }}</th></tr></thead>
                <tbody>
                @forelse ($rows as $row)
                    <tr>
                        <td><a class="underline" href="{{ route('admin.aid-types.edit', $row) }}" dir="auto">{{ $row->displayName() }}</a></td>
                        <td>{{ $row->category ?: '—' }}</td>
                        <td>{{ $row->is_active ? __('فعّال') : __('غير نشط') }}</td>
                        <td><bdi>{{ $row->code }}</bdi></td>
                    </tr>
                @empty
                    <tr><td colspan="4">{{ __('لا توجد أنواع مساعدة مطابقة.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $rows->links() }}
    </div>
    <form class="card space-y-3" method="POST" action="{{ $aidType ? route('admin.aid-types.update', $aidType) : route('admin.aid-types.create') }}">
        @csrf
        @if ($aidType) @method('PUT') @endif
        <h2>{{ $aidType ? __('تعديل نوع المساعدة') : __('إضافة نوع مساعدة') }}</h2>
        <x-field name="name" :label="__('الاسم بالعربية')" :value="$aidType?->name" dir="rtl" required />
        <x-field name="name_en" :label="__('الاسم بالإنجليزية')" :value="$aidType?->name_en" dir="ltr" />
        <x-field name="category" :label="__('التصنيف')" :value="$aidType?->category" />
        <x-field name="unit" :label="__('الوحدة')" :value="$aidType?->unit ?? 'unit'" required />
        <label class="block">{{ __('الوصف') }}<textarea class="mt-1 w-full" name="description" rows="3">{{ old('description', $aidType?->description) }}</textarea></label>
        <x-select name="is_active" :label="__('الحالة')" :value="(int) ($aidType?->is_active ?? true)" :options="[1=>__('فعّال'), 0=>__('غير نشط')]" />
        <button class="btn btn-primary">{{ __('حفظ') }}</button>
        @if ($aidType)<a class="btn btn-light" href="{{ route('admin.aid-types.index') }}">{{ __('إضافة نوع مساعدة') }}</a>@endif
    </form>
</div>
@endsection
