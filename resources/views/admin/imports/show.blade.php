@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('معاينة الاستيراد'))
@section('width', 'max-w-5xl')
@section('content')
<x-back-link :href="route('admin.imports.index')" class="mb-2" />
@php $ar = ['new' => \App\Support\LocalizedText::display('جديد'), 'exists_same' => \App\Support\LocalizedText::display('موجود ومطابق'), 'exists_diff' => \App\Support\LocalizedText::display('موجود باختلافات'), 'duplicate_in_file' => \App\Support\LocalizedText::display('مكرر في الملف'), 'needs_repair' => __('يحتاج إصلاحًا'), 'review_match' => __('مطابقة تحتاج مراجعة'), 'ignored' => __('متجاهل'), 'invalid' => \App\Support\LocalizedText::display('غير صالح'), 'matched' => \App\Support\LocalizedText::display('مطابق'), 'unmatched' => \App\Support\LocalizedText::display('غير موجود')]; @endphp
<x-page-heading :title="$b->file_name" />
@if (in_array($b->status, ['queued', 'confirming', 'rechecking'], true))
    <div class="card" role="status">
        <x-loading>{{ match ($b->status) { 'queued' => __('الملف في الطابور.'), 'rechecking' => __('تجري إعادة الفحص في الخلفية.'), default => __('تأكيد الدفعة في الطابور.') } }} {{ \App\Support\LocalizedText::display('يمكنك متابعة الدفعة من سجل الاستيراد.') }}</x-loading>
        <a class="btn btn-light btn-sm ms-2" href="{{ route('admin.imports.show', $b->id) }}">{{ \App\Support\LocalizedText::display('تحديث الحالة') }}</a>
    </div>
@elseif ($b->status === 'failed')
    <x-alert type="error" title="{{ \App\Support\LocalizedText::display('تعذّرت معالجة الدفعة') }}">{{ $counts['failure'] ?? \App\Support\LocalizedText::display('راجع الملف ثم أعد رفعه.') }}</x-alert>
@else
@php
    $existing = ($counts['exists_same'] ?? 0) + ($counts['exists_diff'] ?? 0);
    $invalid = ($counts['invalid'] ?? 0) + ($counts['unmatched'] ?? 0);
    $valid = $existing + ($counts['new'] ?? 0) + ($counts['matched'] ?? 0);
    $total = array_sum(array_filter($counts, 'is_int'));
    $relationships = $counts['relationships'] ?? [];
    $summary = ['إجمالي الصفوف' => $total, 'صفوف صالحة' => $valid, 'صفوف غير صالحة' => $invalid,
        'هويات مكررة' => $counts['duplicate_in_file'] ?? 0, 'مستفيدون موجودون' => $counts['review']['existing'] ?? $existing,
        'والدان غير موجودين' => $relationships['missing_parent'] ?? 0,
        'أزواج غير موجودين' => $relationships['missing_spouse'] ?? 0,
        'تعارضات القرابة' => $relationships['conflict'] ?? 0,
        'مواقع غير مطابقة' => $counts['review']['geography'] ?? 0];
    if ($b->type === 'beneficiaries') {
        $summary += ['مستفيدون جدد' => $counts['new'] ?? 0, 'صفوف بإصلاحات آمنة' => $counts['review']['repaired'] ?? 0,
            'يحتاج إصلاحًا' => $counts['needs_repair'] ?? 0, 'تعارضات بيانات المستفيدين' => $counts['exists_diff'] ?? 0,
            'مطابقات تحتاج مراجعة' => $counts['review_match'] ?? 0, 'مطابقات محتملة وتشابه أسماء' => $counts['review']['possible'] ?? 0,
            'قرائن متعارضة' => $counts['review']['high'] ?? 0, 'متجاهل' => $counts['ignored'] ?? 0];
    }
@endphp
<p class="mb-3 text-sm">{{ \App\Support\Labels::get(\App\Support\Labels::IMPORT_STATUS, $b->status) }}</p>
@if ($b->status === 'preview' && $total === 0)<p class="mb-3">{{ __('القالب صالح ولا يحتوي على بيانات للاستيراد.') }}</p>@endif
<dl class="mb-4 grid grid-cols-2 gap-2 sm:grid-cols-3">
    @foreach ($summary as $label => $number)
        <div class="rounded border p-2"><dt class="text-sm">{{ __($label) }}</dt><dd class="font-semibold">{{ $number }}</dd></div>
    @endforeach
</dl>
@if (isset($counts['confirmation_error']))<x-alert type="error">{{ \App\Support\LocalizedText::display($counts['confirmation_error']) }}</x-alert>@endif
@if (isset($counts['result']))
    <dl class="mb-4 grid grid-cols-2 gap-2 sm:grid-cols-4">
        @foreach (['created' => \App\Support\LocalizedText::display('أضيفت'), 'updated' => \App\Support\LocalizedText::display('حُدّثت'), 'matched' => \App\Support\LocalizedText::display('طابقت السجل'), 'skipped' => \App\Support\LocalizedText::display('تُخطّيت')] as $key => $label)
            <div class="rounded border p-2"><dt class="text-sm">{{ $label }}</dt><dd class="font-semibold">{{ $counts['result'][$key] ?? 0 }}</dd></div>
        @endforeach
    </dl>
    @if (isset($counts['result']['relationships']))
        <p class="mb-4 text-sm">
            {{ __('روابط قرابة محفوظة') }} · {{ $counts['result']['relationships']['linked'] }}
            <span class="ms-4">{{ __('روابط تحتاج إلى مراجعة') }} · {{ $counts['result']['relationships']['unresolved'] }}</span>
        </p>
    @endif
@endif
<div class="mb-3 flex flex-wrap items-end gap-2">
    <form method="GET" action="{{ route('admin.imports.show', $b->id) }}" class="flex items-end gap-2">
        <x-select name="status" :label="__('الحالة')" :options="$ar" :value="$filter" :placeholder="__('الكل')" />
        <button class="btn btn-light btn-sm">{{ __('تصفية') }}</button>
    </form>
    <form method="POST" action="{{ route('admin.exports.import-errors', $b->id) }}">@csrf<input type="hidden" name="format" value="xlsx"><button class="btn btn-light btn-sm">{{ __('تنزيل تقرير الأخطاء') }}</button></form>
    @if ($b->type === 'beneficiaries' && $b->status === 'preview')
        <a class="btn btn-light btn-sm" href="{{ route('admin.imports.repaired', $b->id) }}">{{ __('تنزيل الصفوف القابلة للاستيراد') }}</a>
    @endif
</div>
@if ($b->type === 'beneficiaries' && $b->status === 'preview' && $total > 0)
    <div class="card mb-3 space-y-3">
        <p>{{ __('طبّق النظام إصلاحات التنسيق الآمنة في المعاينة. راجع القيم المقترحة قبل تأكيد الاستيراد.') }}</p>
        <form method="POST" action="{{ route('admin.imports.review', $b->id) }}" class="flex flex-wrap items-end gap-2">
            @csrf
            <x-select name="date_order" :label="__('ترتيب التواريخ الملتبسة في كامل الملف')" :options="['dmy'=>__('يوم / شهر / سنة'),'mdy'=>__('شهر / يوم / سنة')]" :placeholder="__('اختر')" />
            <button class="btn btn-light btn-sm" name="action" value="date_order">{{ __('اعتماد هذا الترتيب وإعادة الفحص') }}</button>
            <button class="btn btn-light btn-sm" name="action" value="recheck">{{ __('إعادة الفحص') }}</button>
        </form>
    </div>
@endif

<form id="confirm-import" method="POST" action="{{ route('admin.imports.confirm', $b->id) }}"
    data-import-review="{{ $b->id }}-{{ $counts['review_revision'] ?? 'initial' }}">
    @csrf
    <input type="hidden" name="review_revision" value="{{ $counts['review_revision'] ?? '' }}">
</form>
<div class="data-panel">
<table class="w-full text-sm">
    <thead class="bg-slate-100"><tr><th class="p-2 text-start">{{ \App\Support\LocalizedText::display('سطر') }}</th><th class="p-2 text-start">{{ \App\Support\LocalizedText::display('رقم الهوية') }}</th><th class="p-2 text-start">{{ \App\Support\LocalizedText::display('الحالة') }}</th><th class="p-2 text-start">{{ \App\Support\LocalizedText::display('التفاصيل') }}</th>@if ($b->status === 'preview' && $b->type === 'beneficiaries')<th class="p-2">{{ \App\Support\LocalizedText::display('تحديث؟') }}</th>@endif</tr></thead>
    <tbody>
    @foreach ($rows as $r)
        @php
            $diff = $r->diff ? json_decode($r->diff, true) : [];
            $data = json_decode($r->data, true) ?: [];
            $formulaCells = $data['formula_cells'] ?? [];
            $sheet = $r->original_sheet ?: match ($r->source_sheet) {
                'children' => __('أبناء'), 'beneficiaries' => __('المستفيدون'), default => null,
            };
        @endphp
        <tr class="border-t"><td class="p-2">{{ $sheet ? $sheet.' · ' : '' }}{{ $r->source_line ?? $r->line }}@if ($r->serial_number)<small class="block" dir="auto">{{ $r->serial_number }}</small>@endif</td><td class="p-2" dir="ltr">{{ $r->national_id }}</td><td class="p-2">{{ $ar[$r->status] ?? $r->status }}</td>
            <td class="p-2">
                @if ($formulaCells)
                    @foreach ($formulaCells as $issue)<p>{{ \App\Modules\Imports\Services\WorkbookFormulaIssue::describe($issue) }}</p>@endforeach
                    <p>{{ __(\App\Modules\Imports\Services\WorkbookFormulaIssue::REPAIR) }}</p>
                @else
                    {{ \App\Support\LocalizedText::display($r->message) }}
                @endif
                @if ($r->mother_resolution)<p class="text-slate-600">{{ __($r->mother_resolution) }}</p>@endif
                @foreach (explode("\n", (string) $r->relationship_issue) as $warning)
                    @if ($warning !== '')<p class="text-amber-900">{{ __($warning) }}</p>@endif
                @endforeach
                @if ($canView)
                @foreach ($diff as $f => $d)<div>{{ \App\Support\Labels::get(\App\Support\Labels::FIELDS, $f) }} · <bdi>{{ $d['old'] }}</bdi> ← <bdi>{{ $d['new'] }}</bdi></div>@endforeach
                @endif
                @if ($b->type === 'beneficiaries')
                    @foreach (array_filter([$data['full_name_ar'] ?? null, $data['full_name_en'] ?? null]) ?: [$data['full_name'] ?? null] as $name)
                        @if ($name)<div><bdi>{{ $name }}</bdi></div>@endif
                    @endforeach
                @endif
                @if ($b->type === 'beneficiaries')
                    @include('admin.imports.review-row')
                @endif
            </td>
            @if ($b->status === 'preview' && $b->type === 'beneficiaries')<td class="p-2 text-center">@if ($canDecide && $r->status === 'exists_diff')<input form="confirm-import" type="checkbox" name="update[]" value="{{ $r->id }}" aria-label="{{ __('تحديث؟') }}">@endif</td>@endif</tr>
    @endforeach
    </tbody>
</table>
</div>
@if ($b->status === 'preview' && $total > 0)
    @if (!empty($counts['needs_repair']) || !empty($counts['review_match']))
        <p class="mt-3 text-sm">{{ __('التأكيد يتجاوز الصفوف التي ما زالت تحتاج إصلاحًا أو قرار مطابقة.') }}</p>
    @endif
    @if ($b->type === 'list')<div class="mt-3"><x-field name="list_name" form="confirm-import" label="{{ \App\Support\LocalizedText::display('اسم القائمة') }}" /></div>@endif
    <div class="mt-3 flex gap-2"><button form="confirm-import" class="btn btn-primary">{{ \App\Support\LocalizedText::display('تأكيد التنفيذ') }}</button></div>
@endif
<div class="mt-3">{{ $rows->links() }}</div>
@if ($b->status === 'preview')
<form method="POST" action="{{ route('admin.imports.cancel', $b->id) }}" class="mt-2">@csrf<button class="btn btn-light">{{ \App\Support\LocalizedText::display('إلغاء') }}</button></form>
@endif
<p class="mt-3 text-sm text-slate-500">{{ \App\Support\LocalizedText::display('الصفوف المختلفة عن بيانات موجودة لا تُحدَّث إلا إذا علّمتها بنفسك.') }}</p>
<p class="text-sm" data-selected-count aria-live="polite"></p>
@endif
@endsection
