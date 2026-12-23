@php
    $labels = \App\Support\Labels::FORM_FIELDS;
    if ($optional ?? false) {
        unset($labels['beneficiary']);
    }
    $questions = old('fields', ($optional ?? false) && old('revision') !== null ? [] : array_map(function ($field) {
        $field['options'] = implode("\n", array_map(fn ($option) => $option['label'].($option['label_en'] ? ' | '.$option['label_en'] : ''), $field['options']));
        return $field;
    }, $fields));
@endphp
<div class="panel-heading"><h2>{{ __(($optional ?? false) ? 'أسئلة إضافية' : 'الأسئلة') }}</h2><button type="button" data-add-question class="btn btn-light">{{ __('إضافة سؤال') }}</button></div>
<div class="space-y-2" data-questions>
    @foreach ($questions ?: (($optional ?? false) ? [] : [[]]) as $index => $question)
        @include('admin.forms.question', ['question'=>$question,'index'=>$index])
    @endforeach
</div>
<template data-question-template>@include('admin.forms.question', ['question'=>[],'index'=>'INDEX'])</template>
