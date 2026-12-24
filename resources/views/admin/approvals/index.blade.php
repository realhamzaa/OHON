@extends('layouts.app')
@section('title', __('الموافقات'))
@section('content')
<x-page-heading :title="__('الموافقات')" />
<form method="GET" class="card mb-3 grid items-end gap-3 sm:grid-cols-4">
    <x-select name="status" :label="__('الحالة')" :options="['pending'=>__('قيد الانتظار'),'approved'=>__('معتمد'),'rejected'=>__('مرفوض'),'cancelled'=>__('ملغى')]" :value="$filters['status'] ?? null" :placeholder="__('الكل')" />
    <x-select name="type" :label="__('الإجراء')" :options="array_map('__',$types)" :value="$filters['type'] ?? null" :placeholder="__('الكل')" />
    <x-select name="center" :label="__('المركز')" :options="$centers" :value="$filters['center'] ?? null" :placeholder="__('الكل')" />
    <button class="btn btn-light">{{ __('بحث') }}</button>
</form>
<div class="space-y-3">
    @forelse ($rows as $row)
        <details class="card">
            <summary class="cursor-pointer">
                <strong>{{ __($types[$row->type] ?? $row->type) }}</strong>
                · {{ $row->requester_name }} · {{ $row->center_name ?? __('المنظمة') }} · <bdi>{{ substr($row->created_at,0,16) }}</bdi>
                <x-badge>{{ __(['pending'=>'قيد الانتظار','approved'=>'معتمد','rejected'=>'مرفوض','cancelled'=>'ملغى'][$row->status] ?? $row->status) }}</x-badge>
            </summary>
            @php
                $changes=json_decode($row->payload,true) ?: [];
                $visible=\Illuminate\Support\Arr::only($changes,['name','to','reason','quantity','delta','movement','mode','base_quantity']);
                if (isset($changes['dates']) && array_is_list($changes['dates'])) {
                    $visible['scheduled_dates'] = implode(' · ', $changes['dates']);
                    $visible['daily_capacity'] = $changes['daily_capacity'];
                } elseif (isset($changes['dates'])) {
                    $visible += \Illuminate\Support\Arr::only($changes['dates'], ['starts_on','ends_on']);
                }
                if (isset($changes['early_delivery'])) {
                    $visible['early_delivery'] = $changes['early_delivery'] === 'block' ? __('منع التسليم حتى يوم الموعد') : __('تنبيه الموظف والسماح بالتسليم');
                }
                if (isset($changes['scheduled_on'])) $visible['scheduled_on'] = $changes['scheduled_on'];
                if (isset($changes['profile']['name'])) $visible['name']=$changes['profile']['name'];
                $fields=['name'=>'الاسم','to'=>'الحالة','reason'=>'السبب','quantity'=>'الكمية','delta'=>'مقدار التعديل',
                    'movement'=>'حركة المخزون','mode'=>'النمط','base_quantity'=>'الكمية الأساسية','starts_on'=>'تاريخ البداية','ends_on'=>'تاريخ النهاية',
                    'early_delivery'=>'التسليم قبل الموعد','scheduled_on'=>'يوم التوزيع','scheduled_dates'=>'أيام التوزيع','daily_capacity'=>'أقصى عدد استحقاقات لكل مركز يوميًا'];
            @endphp
            <p class="my-2" dir="auto">{{ $row->reason }}</p>
            <dl class="grid gap-2 text-sm sm:grid-cols-2">
                @foreach ($visible as $key=>$value)
                    <div><dt>{{ __($fields[$key]) }}</dt><dd dir="auto">{{ $value ?: '—' }}</dd></div>
                @endforeach
            </dl>
            @foreach ($decisions->get($row->id,[]) as $decision)
                <p class="my-2 text-sm">{{ $decision->decision==='approve' ? __('موافقة') : __('رفض') }} · <bdi>{{ substr($decision->created_at,0,16) }}</bdi> · {{ $decision->reason }}</p>
            @endforeach
            @if ($svc->canDecide($org,$row,auth()->user()))
                <form method="POST" action="{{ route('admin.approvals.decide',$row->id) }}" class="mt-3 flex flex-wrap items-end gap-2" data-confirm="{{ __('تأكيد تسجيل القرار؟') }}">
                    @csrf
                    <x-field name="reason" :id="'decision-'.$row->id" :label="__('السبب')" maxlength="500" />
                    <button name="decision" value="approve" class="btn btn-primary">{{ __('موافقة') }}</button>
                    <button name="decision" value="reject" class="btn btn-danger">{{ __('رفض') }}</button>
                </form>
            @endif
            @if ($row->status==='pending' && ($row->requested_by===auth()->id() || $canConfigure))
                <form method="POST" action="{{ route('admin.approvals.decide',$row->id) }}" class="mt-2" data-confirm="{{ __('تأكيد إلغاء الطلب؟') }}">
                    @csrf
                    <button name="decision" value="cancel" class="btn btn-light">{{ __('إلغاء الطلب') }}</button>
                </form>
            @endif
        </details>
    @empty
        <x-empty>{{ __('لا توجد طلبات موافقة مطابقة.') }}</x-empty>
    @endforelse
</div>
@if ($canConfigure)
<section class="card mt-4">
    <h2 class="mb-3">{{ __('سياسات الموافقة') }}</h2>
    @foreach ($actions as $key=>$label)
        @php $steps=$policies[$key] ?? []; @endphp
        <details class="border-t py-2">
            <summary class="cursor-pointer">{{ __($label) }} · {{ $steps ? count($steps).' '.__('خطوات') : ($key==='stock_adjustment' && $policies[$key]===null ? __('السياسة السابقة') : __('تنفيذ مباشر')) }}</summary>
            <form method="POST" action="{{ route('admin.approvals.policy') }}" class="space-y-2 p-2">
                @csrf
                <input type="hidden" name="action" value="{{ $key }}">
                @for ($i=0;$i<3;$i++)
                    <div class="grid gap-2 sm:grid-cols-2">
                        <x-select :name="'steps['.$i.'][kind]'" :label="__('خطوة الموافقة').' '.($i+1)" :value="$steps[$i]['kind'] ?? ''"
                            :options="['administrator'=>__('مدير المنظمة'),'supervisor'=>__('مشرف موافقات'),'designated'=>__('موظف محدد')]" :placeholder="__('بدون')" />
                        <x-select :name="'steps['.$i.'][user_id]'" :label="__('المعتمد المحدد')" :value="$steps[$i]['user_id'] ?? null" :options="$staff" :placeholder="__('اختر')" />
                    </div>
                @endfor
                <button class="btn btn-primary">{{ __('حفظ') }}</button>
            </form>
        </details>
    @endforeach
    <details class="mt-4">
        <summary class="cursor-pointer">{{ __('خطوات الموافقات السابقة') }}</summary>
        @foreach ($flows as $type=>$steps)
            <form method="POST" action="{{ route('admin.approvals.flows') }}" class="mt-2 rounded border p-3">
                @csrf
                <input type="hidden" name="type" value="{{ $type }}">
                <strong>{{ __($types[$type]) }}</strong>
                <div class="grid gap-2 sm:grid-cols-3">
                    @for ($i=0;$i<5;$i++)
                        <x-select name="steps[]" :label="__('خطوة الموافقة').' '.($i+1)" :value="$steps[$i] ?? null" :options="collect($permissions)->mapWithKeys(fn ($permission)=>[$permission=>\App\Modules\Access\Services\PermissionCatalog::label($permission)])" :placeholder="__('بدون')" />
                    @endfor
                </div>
                <button class="btn btn-light mt-2">{{ __('حفظ') }}</button>
            </form>
        @endforeach
    </details>
</section>
@endif
@endsection
