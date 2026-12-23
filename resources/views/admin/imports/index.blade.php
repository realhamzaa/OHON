@extends('layouts.app')
@section('title', __('الاستيراد والتصدير'))
@section('width', 'max-w-6xl')
@section('content')
<x-page-heading :title="__('الاستيراد والتصدير')" />
<div class="module-grid mb-5">
    <section class="card">
        <div class="panel-heading"><h2>{{ __('الاستيراد') }}</h2><a href="{{ route('admin.imports.workbook') }}">{{ __('تنزيل قالب Excel') }}</a></div>
        <form method="POST" action="{{ route('admin.imports.upload') }}" enctype="multipart/form-data" class="space-y-3">
            @csrf
            <x-select name="type" :label="__('النوع')" :options="['beneficiaries' => __('استيراد مستفيدين'), 'list' => __('القوائم المحفوظة')]" />
            <label class="block">{{ __('الملف') }} <input type="file" name="file" required accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" class="mt-1 w-full"></label>
            <p class="text-sm text-slate-600">{{ __('يقبل CSV وXLSX. اكتب أرقام الهوية كنص لحفظ الأصفار الأولى.') }}</p>
            <button class="btn btn-primary">{{ __('رفع ومعاينة') }}</button>
        </form>
    </section>
    <section class="card">
        <div class="panel-heading"><h2>{{ __('ملفات التصدير') }}</h2><a href="{{ route('admin.exports.index') }}">{{ __('فتح') }}</a></div>
        <form method="POST" action="{{ route('admin.exports.beneficiaries') }}" class="space-y-3">
            @csrf
            <x-select name="format" :label="__('الصيغة')" :options="['csv' => 'CSV', 'xlsx' => 'Excel (XLSX)']" />
            <button class="btn btn-primary">{{ __('تصدير المستفيدين في الخلفية') }}</button>
        </form>
    </section>
</div>
<div class="dashboard-layout">
    <section class="card">
        <div class="panel-heading"><h2>{{ __('سجل الاستيراد') }}</h2></div>
        <ul class="panel-list">
            @forelse ($batches as $batch)
                <li>
                    <div>
                        <a class="font-semibold hover:underline" href="{{ route('admin.imports.show', $batch->id) }}"><bdi>{{ $batch->file_name }}</bdi></a>
                        <div class="record-meta">{{ \App\Support\Labels::get(\App\Support\Labels::IMPORT_TYPE, $batch->type) }} · <time><bdi>{{ substr((string) $batch->created_at, 0, 16) }}</bdi></time></div>
                    </div>
                    <x-badge>{{ \App\Support\Labels::get(\App\Support\Labels::IMPORT_STATUS, $batch->status) }}</x-badge>
                </li>
            @empty
                <li>{{ __('لا توجد عمليات استيراد.') }}</li>
            @endforelse
        </ul>
        {{ $batches->links() }}
    </section>
    <section class="card">
        <div class="panel-heading"><h2>{{ __('سجل طلبات التصدير') }}</h2></div>
        <ul class="panel-list">
            @forelse ($exports as $event)
                @php($info = json_decode((string) $event->new_values, true) ?: [])
                <li><div>
                    {{ ($info['scope'] ?? '') === 'campaign' ? ($info['campaign'] ?? __('حملة')) : __('سجل المستفيدين') }} · <bdi>{{ strtoupper($info['format'] ?? '') }}</bdi>
                    <div class="record-meta">{{ $event->actor ?? __('النظام') }}</div>
                </div><time><bdi>{{ substr((string) $event->created_at, 0, 16) }}</bdi></time></li>
            @empty
                <li>{{ __('لا توجد طلبات تصدير.') }}</li>
            @endforelse
        </ul>
        {{ $exports->links() }}
    </section>
</div>
@endsection
