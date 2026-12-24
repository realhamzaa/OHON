@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('المراكز والمناطق'))
@section('width', 'max-w-5xl')
@section('content')
<x-page-heading :title="__('المراكز والمناطق')" />
<div class="grid gap-4 lg:grid-cols-2">
<section class="space-y-3">
    <h2>{{ \App\Support\LocalizedText::display('المراكز') }}</h2>
    <x-action-drawer :label="__('إضافة مركز')" :open="$errors->any()">
<form method="POST" action="{{ route('admin.geo.centers.store') }}" class="space-y-3">
        @csrf
        <x-field name="name" label="{{ \App\Support\LocalizedText::display('اسم المركز') }}" required />
        <x-field name="phone" :label="__('الهاتف')" dir="ltr" />
        <x-address-fields :nodes="$geoNodes" uid="new-center" :with-line="false" required />
        <x-field name="address" :label="__('العنوان التفصيلي')" />
        <button class="btn btn-primary">{{ \App\Support\LocalizedText::display('إضافة مركز') }}</button>
    </form>
</x-action-drawer>
    <form method="GET" class="flex items-end gap-2">
        <x-select name="center_area" :label="__('موقع المركز')" :options="$areaOptions->mapWithKeys(fn ($area)=>[$area->id=>$area->displayName()])" :value="request('center_area')" :placeholder="__('الكل')" />
        <button class="btn btn-light">{{ __('بحث') }}</button>
    </form>
    @forelse ($centerCards as $location => $group)
        <details class="card" open>
            <summary class="cursor-pointer font-semibold">{{ $group->first()->area?->displayName() ?? __('مراكز تحتاج إلى تحديد موقع') }} · {{ $group->count() }}</summary>
            @foreach ($group as $c)
                <div class="mt-2 border-t pt-2">
                    <div class="flex flex-wrap justify-between gap-2">
                        <a class="underline" href="{{ route('admin.centers.show', $c) }}">{{ $c->name }}</a>
                        <form method="POST" action="{{ route('admin.geo.centers.toggle', $c) }}">@csrf<button class="btn btn-light btn-sm">{{ $c->is_active ? __('تعطيل') : __('تفعيل') }}</button></form>
                    </div>
                    <p class="text-sm">{{ $c->address }} @unless ($c->is_active)<x-badge>{{ __('معطّل') }}</x-badge>@endunless</p>
                    <x-action-drawer :label="__('تعديل المركز')">
                        <form method="POST" action="{{ route('admin.geo.centers.update', $c) }}" class="space-y-3">
                            @csrf @method('PUT')
                            <x-field name="name" :id="'center-name-'.$c->id" :label="__('اسم المركز')" :value="$c->name" required />
                            <x-field name="phone" :id="'center-phone-'.$c->id" :label="__('الهاتف')" :value="$c->phone" />
                            <x-address-fields :nodes="$geoNodes" :path="app(\App\Modules\Geo\Services\AddressService::class)->path($c->organization_id,$c->area_id)" :uid="'center-'.$c->id" :with-line="false" required />
                            <x-field name="address" :id="'center-address-'.$c->id" :label="__('العنوان التفصيلي')" :value="$c->address" />
                            <button class="btn btn-primary">{{ __('حفظ') }}</button>
                        </form>
                    </x-action-drawer>
                </div>
            @endforeach
        </details>
    @empty
        <x-empty>{{ __('لا توجد مراكز مطابقة.') }}</x-empty>
    @endforelse
</section>
<section class="space-y-3">
    <h2 class="text-xl font-bold">{{ \App\Support\LocalizedText::display('المناطق') }}</h2>
    <x-action-drawer :label="__('إضافة منطقة')" :open="$errors->any()">
<form method="POST" action="{{ route('admin.geo.areas.store') }}" class="space-y-3">
        @csrf
        <label class="block text-sm font-medium">{{ \App\Support\LocalizedText::display('المستوى') }}</label>
        <select name="level" class="w-full rounded border border-slate-300 bg-white p-2">@foreach ($levels as $k => $v)<option value="{{ $k }}">{{ \App\Support\LocalizedText::display((string) $v) }}</option>@endforeach</select>

        <x-field name="name" label="{{ \App\Support\LocalizedText::display('اسم المنطقة') }}" required /><x-field name="name_en" label="{{ \App\Support\LocalizedText::display('الاسم بالإنجليزية') }}" dir="ltr" />
        <label class="block text-sm font-medium">{{ \App\Support\LocalizedText::display('المنطقة الأم') }}</label>
        <select name="parent_id" class="w-full rounded border border-slate-300 bg-white p-2"><option value="">-- {{ \App\Support\LocalizedText::display('بدون') }} --</option>@foreach ($areaOptions as $a)<option value="{{ $a->id }}">{{ $a->displayName() }}</option>@endforeach</select>
        <button class="btn btn-primary">{{ \App\Support\LocalizedText::display('إضافة منطقة') }}</button>
    </form>
</x-action-drawer>
    <x-action-drawer :label="__('المستويات الجغرافية')">
        <form class="space-y-3" method="POST" action="{{ route('admin.geo.levels.save') }}">
            @csrf
            <x-select name="key" :label="__('تعديل مستوى موجود')" :options="$levels" :placeholder="__('إضافة مستوى جديد')" />
            <x-field name="name" id="level-ar" :label="__('الاسم بالعربية')" required />
            <x-field name="name_en" id="level-en" :label="__('الاسم بالإنجليزية')" />
            <x-select name="parent_level" :label="__('المستوى الأم')" :options="$levels" :placeholder="__('بدون')" />
            <button class="btn btn-primary">{{ __('حفظ المستوى') }}</button>
        </form>
    </x-action-drawer>
    <form method="GET" class="grid items-end gap-2 sm:grid-cols-2">
        <x-field name="q" :label="__('بحث')" :value="request('q')" />
        <x-select name="status" :label="__('الحالة')" :options="['active'=>__('نشطة'),'inactive'=>__('غير نشطة')]" :value="request('status')" :placeholder="__('الكل')" />
        <x-select name="level" :label="__('المستوى')" :options="$levels" :value="request('level')" :placeholder="__('الكل')" />
        <button class="btn btn-light">{{ __('بحث') }}</button>
    </form>
    @include('admin.geo.branches',['parent'=>''])
    @if ($children->isEmpty())<x-empty>{{ __('لا توجد مناطق مطابقة.') }}</x-empty>@endif
</section>
</div>
@endsection
