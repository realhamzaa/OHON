@extends('layouts.app')
@section('title', __('النماذج المنشورة'))
@section('width', 'max-w-4xl')
@section('content')
<x-page-heading :title="__('النماذج المنشورة')" />
<div class="grid gap-3 sm:grid-cols-2">
    @forelse ($forms as $form)
        <a class="card block" href="{{ route('forms.fill', $form->id) }}">
            <h2 dir="auto">{{ app()->isLocale('en') ? ($form->title_en ?: $form->title) : $form->title }}</h2>
            <p class="text-sm" dir="auto">{{ app()->isLocale('en') ? ($form->description_en ?: $form->description) : $form->description }}</p>
        </a>
    @empty
        <x-empty>{{ __('لا توجد نماذج منشورة.') }}</x-empty>
    @endforelse
</div>
{{ $forms->links() }}
@endsection
