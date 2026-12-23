@extends('layouts.app', ['standalone' => true])
@php $title = app()->isLocale('en') ? ($form->title_en ?: $form->title) : $form->title; @endphp
@section('title', __('رمز QR وقوالب الطباعة'))
@section('width', 'max-w-4xl')
@push('styles')
<style>
    .form-print-sheet {
        display: grid;
        gap: 7mm;
        width: min(100%, 186mm);
        margin-inline: auto;
        color: #17241f;
    }
    .form-print-piece {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 4mm;
        min-height: 225mm;
        padding: 10mm 7mm;
        border: 1px solid #92b4a5;
        border-block-start: 3mm solid #12624e;
        background: #fff;
        text-align: center;
        break-inside: avoid;
    }
    .form-print-piece h2 {
        color: #124d3e;
        font-size: clamp(1.5rem, 4vw, 2.2rem);
        line-height: 1.2;
        overflow-wrap: anywhere;
    }
    .form-print-organization { font-weight: 650; }
    .form-print-call { font-size: 1.1rem; }
    .form-print-url { font-size: .82rem; overflow-wrap: anywhere; }
    .form-print-code { display: block; width: min(100%, 82mm); height: auto; background: #fff; }
    .form-print-sheet--cards .form-print-piece {
        min-height: 107mm;
        gap: 2mm;
        padding: 4mm 5mm;
        border: 1px dashed #57736a;
    }
    .form-print-sheet--cards .form-print-piece h2 { font-size: 1.35rem; }
    .form-print-sheet--cards .form-print-code { width: min(100%, 52mm); }
    .form-print-sheet--mono .form-print-piece { border: 1px solid #111; }
    .form-print-sheet--mono .form-print-piece, .form-print-sheet--mono h2 { color: #111; }
    @page { size: A4 portrait; margin: 12mm; }
    @media print {
        .form-print-piece {
            print-color-adjust: exact;
            -webkit-print-color-adjust: exact;
        }
    }
</style>
@endpush
@section('content')
<section class="card mb-4 space-y-3 no-print">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <x-back-link :href="route('admin.forms.editor', $form->id)" />
        <button type="button" class="btn btn-primary" onclick="window.print()">{{ __('طباعة أو حفظ PDF') }}</button>
    </div>
    <h1 class="text-lg font-semibold">{{ __('رمز QR وقوالب الطباعة') }}</h1>
    <nav class="flex flex-wrap gap-2" aria-label="{{ __('قوالب الطباعة') }}">
        @foreach ($templates as $key => $label)
            <a class="btn {{ $template === $key ? 'btn-primary' : 'btn-light' }}"
                href="{{ route('admin.forms.print', ['id'=>$form->id, 'template'=>$key]) }}"
                @if ($template === $key) aria-current="page" @endif>{{ __($label) }}</a>
        @endforeach
    </nav>
    @if ($local)
        <x-alert>{{ __('الرابط الحالي يعمل على هذا الجهاز فقط. افتح لوحة OHON بعنوان الخادم الذي يمكن للناس الوصول إليه، ثم اطبع الرمز من هناك.') }}</x-alert>
    @elseif ($requiresHttps)
        <x-alert>{{ __('نموذج تسجيل البيانات يحتاج HTTPS حتى يفتحه الناس من أجهزة أخرى. افتح لوحة OHON عبر عنوان HTTPS قبل الطباعة.') }}</x-alert>
    @endif
</section>
<section class="form-print-sheet form-print-sheet--{{ $template }}">
    @for ($copy = 0; $copy < ($template === 'cards' ? 2 : 1); $copy++)
        <article class="form-print-piece">
            @if ($organization)<p class="form-print-organization"><bdi>{{ $organization }}</bdi></p>@endif
            <h2><bdi>{{ $title }}</bdi></h2>
            <img class="form-print-code" src="{{ $qrImage }}" width="512" height="512" alt="{{ __('رمز QR لفتح النموذج') }}">
            <p class="form-print-call">{{ __('امسح الرمز بكاميرا هاتفك لفتح النموذج.') }}</p>
            @if (!$form->anonymous)
                <p>{{ __('يتطلب هذا النموذج تسجيل الدخول.') }}</p>
            @endif
            <a class="form-print-url" href="{{ $publicUrl }}"><bdi dir="ltr">{{ $publicUrl }}</bdi></a>
        </article>
    @endfor
</section>
@endsection
