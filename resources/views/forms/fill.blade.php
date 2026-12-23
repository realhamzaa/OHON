@extends('layouts.app')
@section('title', app()->isLocale('en') ? ($form->title_en ?: $form->title) : $form->title)
@section('width', 'max-w-3xl')
@section('content')
@php
    $english = app()->isLocale('en');
@endphp
<x-page-heading :title="$english ? ($form->title_en ?: $form->title) : $form->title" :description="$english ? ($form->description_en ?: $form->description) : $form->description" />
@if ($preview)<x-alert>{{ __('معاينة فقط') }}</x-alert>@endif
<form class="card space-y-4" method="POST" action="{{ route('forms.submit',$form->id) }}">
    @csrf
    <input type="hidden" name="revision" value="{{ $form->revision }}">
    @include('forms.questions')
    @unless ($preview)<button class="btn btn-primary">{{ __('إرسال') }}</button>@endunless
</form>
@endsection
