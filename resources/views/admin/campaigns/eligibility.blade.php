@extends('layouts.app')
@section('title',__('معاينة المطابقين'))
@section('content')
<x-page-heading :title="__('معاينة المطابقين')" :description="$campaign->name">
    <x-slot:actions><a class="btn btn-light" href="{{ route('admin.campaigns.show',$campaign) }}">{{ __('رجوع') }}</a></x-slot:actions>
</x-page-heading>
<section class="card">
    <p>{{ $mode === 'household' ? __('عدد الأسر المطابقة') : __('عدد المستفيدين المطابقين') }} <strong>{{ $total }}</strong></p>
    @if ($tree)<div class="mt-3">@include('admin.campaigns.rule-summary',['node'=>$tree])</div>@endif
    @if ($lookup)
        <div class="mt-3 border-t py-3">
            @if ($selected)
                <strong>{{ $selected->displayName() }}</strong> · {{ $eligible ? __('مطابق') : __('غير مطابق') }}
                @if (!$selected->is_active)<p>{{ __('المستفيد غير نشط.') }}</p>@endif
                @if ($checks)@include('admin.campaigns.rule-result',['check'=>$checks])@endif
                @if (!$modeMatches)<p>{{ $mode === 'individual' ? __('عضو الأسرة يستلم من خلال استحقاق أسرته فقط.') : __('المستفيد لا ينتمي إلى أسرة.') }}</p>@endif
                @if (!$eligible && $modeMatches && $selected->is_active && ($checks['matches'] ?? true))<p>{{ __('لا يطابق شروط المنطقة أو الأسرة الأساسية.') }}</p>@endif
            @else
                <p>{{ __('لم يوجد مستفيد برقم الهوية المدخل.') }}</p>
            @endif
        </div>
    @endif
    <ul class="mt-3 divide-y">
        @foreach ($sample as $person)
            <li class="py-2"><a class="underline" href="{{ route('admin.beneficiaries.show',$person) }}">{{ $person->displayName() }}</a></li>
        @endforeach
    </ul>
</section>
@endsection
