@extends('layouts.app')
@section('title', __(\App\Support\LocalizedText::display('ملفات التصدير')))
@section('content')
<x-page-heading :title="__('ملفات التصدير')" />
<p class="mb-3">{{ __('هذا الملف كبير. أرسل طلبًا لتجهيزه في الخلفية.') }}</p>
<form method="POST" action="{{ match ($scope) {
    'campaign' => route('admin.exports.campaign', $filters['campaign_id']),
    'report' => route('admin.exports.report', $filters['report_key']),
    'import-errors' => route('admin.exports.import-errors', $filters['batch_id']),
    'import-repaired' => route('admin.exports.import-repaired', $filters['batch_id']),
    'center-beneficiaries' => route('center.exports.create', 'beneficiaries'),
    'center-receipts' => route('center.exports.create', 'receipts'),
    default => route('admin.exports.beneficiaries'),
} }}">
    @csrf
    @foreach ($filters as $field => $value)
        @if ($value !== null && ! in_array($field, ['report_key', 'batch_id'], true) && ($scope !== 'campaign' || $field !== 'campaign_id'))<input type="hidden" name="{{ $field }}" value="{{ $value }}">@endif
    @endforeach
    <button class="btn btn-primary">{{ __('تجهيز الملف') }}</button>
</form>
@endsection
