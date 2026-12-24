@extends('layouts.app')
@section('title', __('التقارير'))
@section('content')
<x-page-heading :title="__('التقارير')" />
<div class="module-grid">
    @foreach ($list as $key => $report)
        <a href="{{ route('admin.reports.show', $key) }}" class="card module-link">
            <span class="section-mark" aria-hidden="true">{{ $key === 'audit' ? '↻' : '▥' }}</span>
            <strong>{{ \App\Support\LocalizedText::display($report['title']) }}</strong>
            <span class="crumb-divider" aria-hidden="true"></span>
        </a>
    @endforeach
</div>
@endsection
