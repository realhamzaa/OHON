@extends('layouts.app')
@section('title', __('النماذج'))
@section('content')
<x-page-heading :title="__('النماذج')">
    <x-slot:actions>
        <a class="btn btn-primary" href="{{ route('admin.forms.editor') }}">{{ __('إنشاء نموذج') }}</a>
    </x-slot:actions>
</x-page-heading>
<div class="space-y-2">
    @forelse ($rows as $form)
        <article class="card record-card">
            <div><a class="font-bold underline" href="{{ route('admin.forms.editor',$form->id) }}"><bdi>{{ app()->isLocale('en') ? ($form->title_en ?: $form->title) : $form->title }}</bdi></a>
                <div class="record-meta"><bdi>{{ substr($form->created_at,0,16) }}</bdi></div></div>
            <div class="flex flex-wrap gap-2">
                @if ($form->kind === \App\Modules\Forms\BeneficiaryRegistration::KIND)<x-badge>{{ __('تسجيل بيانات') }}</x-badge>@endif
                <x-badge>{{ __(\App\Support\Labels::FORM_STATES[$form->status]) }}</x-badge>
            </div>
        </article>
    @empty <x-empty>{{ __('لا توجد نماذج بعد.') }}</x-empty>
    @endforelse
    {{ $rows->links() }}
</div>
@endsection
