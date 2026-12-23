@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('أسرة ').$h->code)
@section('width', 'max-w-4xl')
@section('content')
<div class="space-y-4">
<header class="registry-intro">
    <x-back-link :href="route('admin.households.index')" />
    <p class="text-sm">{{ \App\Support\LocalizedText::display('ملف الأسرة') }} · <bdi>{{ $h->code }}</bdi></p>
    <h1>{{ $h->name ?: \App\Support\LocalizedText::display('الأسرة ').$h->code }}</h1>
    <p>{{ \App\Support\LocalizedText::display('العنوان الحالي') }} · {{ $currentAddress?->area?->displayName() ?? \App\Support\LocalizedText::display('المنطقة غير محددة') }} {{ $currentAddress?->address_line }}</p>
    @if ($h->phone)<p>{{ \App\Support\LocalizedText::display('هاتف التواصل') }} · <bdi>{{ $h->phone }}</bdi></p>@endif
    <a class="btn btn-light btn-sm mt-2" href="{{ route('incidents.create',['household'=>$h->id]) }}">{{ __('إرسال بلاغ') }}</a>
</header>
@if ($canManage)
<details class="card">
    <summary class="cursor-pointer font-semibold">{{ \App\Support\LocalizedText::display('تعديل بيانات الأسرة') }}</summary>
    <form method="POST" action="{{ route('admin.households.update', $h) }}" class="mt-3 grid gap-3 sm:grid-cols-3">
        @csrf @method('PUT')
        <x-field name="name" label="{{ \App\Support\LocalizedText::display('اسم الأسرة') }}" :value="$h->name" />
        <x-field name="phone" label="{{ \App\Support\LocalizedText::display('الهاتف') }}" :value="$h->phone" dir="ltr" />
        <button class="btn btn-primary justify-self-start">{{ \App\Support\LocalizedText::display('حفظ البيانات') }}</button>
    </form>
</details>
@endif

<div class="card">
    <h2 class="mb-2 font-bold">{{ \App\Support\LocalizedText::display('الأعضاء الحاليون') }} ({{ $members->count() + $residents->count() }})</h2>
    @forelse ($members as $m)
        <div class="flex flex-wrap items-center justify-between gap-2 border-t py-2">
            <div><a class="text-emerald-800 underline" href="{{ route('admin.beneficiaries.show', $m->beneficiary) }}"><bdi>{{ $m->beneficiary->displayName() }}</bdi></a>
                <span class="text-sm text-slate-500" dir="ltr">{{ $m->beneficiary->national_id }}</span>
                @if ($m->is_head)<span class="rounded bg-amber-100 px-2 text-sm">{{ \App\Support\LocalizedText::display('رب الأسرة') }}</span>@endif
                @if ($m->relationship)<span class="text-sm text-slate-500">({{ \App\Modules\Beneficiaries\Services\FamilyRelationships::label($m->relationship) }})</span>@endif</div>
            @if ($m->beneficiary->override_area_id || $m->beneficiary->override_address_line)
                <span class="text-sm">{{ \App\Support\LocalizedText::display('عنوان خاص') }} · {{ $m->beneficiary->overrideArea?->name }} {{ $m->beneficiary->override_address_line }}</span>
            @endif
            @if ($canManage)<div class="flex gap-2">
                @if (! $m->is_head)
                <form method="POST" action="{{ route('admin.households.head', [$h, $m->beneficiary]) }}">@csrf<button class="btn btn-light btn-sm">{{ \App\Support\LocalizedText::display('تعيين كرب أسرة') }}</button></form>
                @endif
                <form method="POST" action="{{ route('admin.households.members.remove', [$h, $m->beneficiary]) }}" data-confirm="{{ __('إزالة العضو من الأسرة؟') }}">@csrf @method('DELETE')<button class="rounded bg-red-100 px-2 py-1 text-sm text-red-800">{{ \App\Support\LocalizedText::display('إزالة') }}</button></form>
            </div>@endif
        </div>
    @empty @if ($residents->isEmpty())<p class="text-sm text-slate-500">{{ __('لا أعضاء.') }}</p>@endif @endforelse
    @foreach ($residents as $resident)
        <div class="flex flex-wrap justify-between gap-3 border-t py-2">
            <div><bdi>{{ $resident->displayName() }}</bdi> · <bdi>{{ $resident->national_id }}</bdi> · {{ \App\Modules\Beneficiaries\Services\FamilyRelationships::label($resident->relationship) }}
                <span class="text-sm text-slate-600">{{ __('عضو أسرة') }}</span></div>
            @if ($canManage)
                <form method="POST" action="{{ route('admin.households.residents.remove', [$h,$resident->id]) }}" data-confirm="{{ __('إزالة العضو من الأسرة؟') }}">
                    @csrf @method('DELETE')<button class="btn btn-light btn-sm">{{ __('إزالة') }}</button>
                </form>
            @endif
        </div>
    @endforeach
</div>

@if ($canManage)
<form method="POST" action="{{ route('admin.households.members.add', $h) }}" class="space-y-2 card">
    @csrf
    <h2 class="font-bold">{{ __('إضافة عضو للأسرة') }}</h2>
    <x-family-member-fields />
    <label class="flex items-center gap-2"><input type="hidden" name="transfer" value="0"><input type="checkbox" name="transfer" value="1"> {{ __('نقل العضو إذا كان في أسرة أخرى') }}</label>
    <button class="btn btn-primary">{{ __('حفظ') }}</button>
</form>
@endif

<div class="card">
    <h2 class="mb-2 font-bold">{{ \App\Support\LocalizedText::display('العنوان') }}</h2>
    @if ($canManage)<form method="POST" action="{{ route('admin.households.address', $h) }}" class="space-y-3">
        @csrf
        <x-address-fields :nodes="app(\App\Modules\Geo\Services\AddressService::class)->tree($h->organization_id)" uid="hh" />
        @error('area_id')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
        @error('neighborhood_id')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
        <button class="btn btn-dark">{{ \App\Support\LocalizedText::display('تغيير العنوان') }}</button>
    </form>@endif
    <h3 class="mt-4 text-sm font-bold">{{ \App\Support\LocalizedText::display('سجل العناوين') }}</h3>
    @foreach ($addresses as $a)
        <div class="border-t py-1 text-sm">{{ $addr->label($a->area_id, $a->address_line) ?: '-' }}
            <span class="text-slate-500" dir="ltr">{{ $a->valid_from->format('Y-m-d') }} → {{ $a->valid_to?->format('Y-m-d') ?? \App\Support\LocalizedText::display('الآن') }}</span></div>
    @endforeach
    {{ $addresses->links() }}
</div>

<div class="card">
    <h2 class="mb-2 font-bold">{{ \App\Support\LocalizedText::display('الأعضاء السابقون') }}</h2>
    @forelse ($past as $m)
        <div class="border-t py-1 text-sm"><bdi>{{ $m->beneficiary->displayName() }}</bdi> <span class="text-slate-500" dir="ltr">{{ $m->joined_at->format('Y-m-d') }} → {{ $m->left_at->format('Y-m-d') }}</span></div>
    @empty <p class="text-sm text-slate-500">{{ \App\Support\LocalizedText::display('لا يوجد.') }}</p> @endforelse
    @foreach ($formerResidents as $resident)
        <p class="border-t py-1 text-sm"><bdi>{{ $resident->displayName() }}</bdi> · <bdi>{{ $resident->left_at?->toDateString() }}</bdi>
            @if ($resident->linked_beneficiary_id) · {{ __('رُبط بسجل مستفيد') }}@endif
        </p>
    @endforeach
    {{ $past->links() }}
</div>
<section class="card">
    <h2 class="mb-2 font-bold">{{ \App\Support\LocalizedText::display('استحقاقات الأسرة') }}</h2>
    @forelse ($entitlements as $entitlement)
        <p class="border-t py-2">{{ $entitlement->name }} · {{ \App\Support\Labels::get(\App\Support\Labels::ENTITLEMENT, $entitlement->status) }}</p>
    @empty <p class="text-sm text-slate-500">{{ \App\Support\LocalizedText::display('لا توجد استحقاقات مسجّلة للأسرة.') }}</p> @endforelse
    {{ $entitlements->links() }}
</section>
<section class="card">
    <h2 class="mb-2 font-bold">{{ \App\Support\LocalizedText::display('سجلّ تسليم مساعدات الأسرة') }}</h2>
    @forelse ($deliveries as $delivery)
        <p class="border-t py-2">{{ $delivery->name }} · {{ $delivery->recipient_name }} · <bdi>{{ substr((string) $delivery->created_at, 0, 10) }}</bdi>@if ($delivery->cancelled_at) · {{ \App\Support\LocalizedText::display('تسليم ملغى') }}@endif</p>
    @empty <p class="text-sm text-slate-500">{{ \App\Support\LocalizedText::display('لا توجد إيصالات تسليم مسجّلة للأسرة.') }}</p> @endforelse
    {{ $deliveries->links() }}
</section>
</div>
@endsection
