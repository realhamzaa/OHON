@extends('layouts.app')
@section('title', __('الإجابات'))
@section('content')
<x-back-link :href="route('admin.forms.editor',$form->id)" class="mb-2" />
<x-page-heading :title="__('الإجابات')" :description="$form->title">
    <x-slot:actions><a class="btn btn-light" href="{{ route('admin.forms.export',[$form->id]+request()->only('q','status')) }}">{{ __('تصدير Excel') }}</a></x-slot:actions>
</x-page-heading>
<form class="card filter-bar" method="GET">
    <label>{{ __('بحث') }}<input class="mt-1 block" name="q" value="{{ request('q') }}"></label>
    <label>{{ __('الحالة') }}<select class="mt-1 block" name="status"><option value="">{{ __('كل الحالات') }}</option>
        @foreach (\App\Support\Labels::FORM_REVIEWS as $state=>$label)<option value="{{ $state }}" @selected(request('status')===$state)>{{ __($label) }}</option>@endforeach
    </select></label>
    <button class="btn btn-primary">{{ __('بحث') }}</button>
</form>
<div class="space-y-2">
    @forelse ($rows as $row)
        <x-action-drawer :label="__('الإجابة').' · '.substr($row->created_at,0,16).' · '.__(\App\Support\Labels::FORM_REVIEWS[$row->status])" :open="$errors->any()">
            @php $answers = json_decode($row->answers,true); @endphp
            <dl class="panel-list">
                @foreach (json_decode($row->fields,true) as $field)
                    <div><dt>{{ app()->isLocale('en') && $field['label_en'] ? $field['label_en'] : $field['label'] }}</dt><dd><bdi>{{ $forms->answer($field,$answers[$field['key']] ?? null) }}</bdi></dd></div>
                @endforeach
            </dl>
            @if ($row->status==='pending')
                <form class="mt-3 space-y-2" method="POST" action="{{ route('admin.forms.review',[$form->id,$row->id]) }}">
                    @csrf
                    <x-field name="review_note" :label="__('ملاحظة المراجعة')" />
                    <button class="btn btn-primary" name="status" value="approved">{{ __('موافقة') }}</button>
                    <button class="btn btn-danger" name="status" value="rejected">{{ __('رفض') }}</button>
                </form>
            @else <p>{{ $row->review_note }}</p>@endif
        </x-action-drawer>
    @empty <x-empty>{{ __('لا توجد إجابات.') }}</x-empty>
    @endforelse
    {{ $rows->links() }}
</div>
@endsection
