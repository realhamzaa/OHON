@extends('layouts.app')
@section('title', $form?->title ?? __('إنشاء نموذج'))
@section('width', 'max-w-4xl')
@section('content')
<x-back-link :href="route('admin.forms.index')" class="mb-2" />
<x-page-heading :title="$form?->title ?? __('إنشاء نموذج')">
    <x-slot:actions>
        @if ($form)
            <a class="btn btn-light" href="{{ route('admin.forms.preview',$form->id) }}">{{ __('معاينة النموذج') }}</a>
            <a class="btn btn-light" href="{{ route('admin.forms.submissions',$form->id) }}">{{ __('الإجابات') }}</a>
            @if ($form->status === 'published')
                <a class="btn btn-primary" href="{{ route('forms.fill',$form->id) }}">{{ __('فتح النموذج المنشور') }}</a>
                <a class="btn btn-light" href="{{ route('admin.forms.print', $form->id) }}">{{ __('رمز QR وقوالب الطباعة') }}</a>
            @endif
        @endif
    </x-slot:actions>
</x-page-heading>
@if ($form)
<div class="card mb-4 flex flex-wrap items-center gap-2">
    <x-badge>{{ __(\App\Support\Labels::FORM_STATES[$form->status]) }}</x-badge>
    @foreach (\App\Modules\Forms\FormsService::STEPS[$form->status] as $next)
    <form method="POST" action="{{ route('admin.forms.transition',$form->id) }}" @if (in_array($next,['closed','archived'])) data-confirm="{{ __('تأكيد تغيير حالة النموذج؟') }}" @endif>
        @csrf<input type="hidden" name="status" value="{{ $next }}"><button class="btn btn-light btn-sm">{{ __(\App\Support\Labels::FORM_ACTIONS[$next]) }}</button>
    </form>
    @endforeach
    <form method="POST" action="{{ route('admin.forms.duplicate',$form->id) }}">@csrf<button class="btn btn-light btn-sm">{{ __('نسخ النموذج') }}</button></form>
</div>
@endif
@if (!$form || in_array($form->status,['draft','paused']))
    <form data-form-builder method="POST" action="{{ route('admin.forms.save', $form?->id) }}" class="card space-y-4">
        @csrf
        <div class="grid gap-3 sm:grid-cols-2">
            <x-field name="title" :label="__('العنوان بالعربية')" :value="$form?->title" required />
            <x-field name="title_en" :label="__('العنوان بالإنجليزية')" :value="$form?->title_en" dir="ltr" />
            <label>{{ __('الوصف بالعربية') }}<textarea name="description" class="mt-1 w-full">{{ old('description',$form?->description) }}</textarea></label>
            <label>{{ __('الوصف بالإنجليزية') }}<textarea name="description_en" dir="ltr" class="mt-1 w-full">{{ old('description_en',$form?->description_en) }}</textarea></label>
        </div>
        <label class="flex items-center gap-2"><input type="checkbox" name="anonymous" value="1" @checked(old('anonymous',$form?->anonymous))> {{ __('السماح بالإرسال دون تسجيل دخول') }}</label>
        @include('admin.forms.questions')
        <button class="btn btn-primary">{{ __('حفظ') }}</button>
    </form>
@endif
@endsection
