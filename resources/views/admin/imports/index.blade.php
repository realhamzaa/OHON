@extends('layouts.app')
@section('title', 'الاستيراد والتصدير')
@section('width', 'max-w-4xl')
@section('content')
<h1 class="mb-3 text-xl font-bold">الاستيراد والتصدير</h1>
<form method="POST" action="{{ route('admin.imports.upload') }}" enctype="multipart/form-data" class="mb-6 space-y-2 card">@csrf
    <select name="type" class="w-full rounded border border-slate-300 bg-white p-2"><option value="beneficiaries">استيراد مستفيدين</option><option value="list">استيراد قائمة محفوظة (أرقام هوية)</option></select>
    <input type="file" name="file" accept=".csv,text/csv" class="w-full rounded border p-2">
    <p class="text-sm text-slate-600">الملف بصيغة CSV. في Excel: حفظ باسم ← «CSV UTF-8». <a class="text-emerald-700 underline" href="{{ route('admin.imports.template') }}">تنزيل القالب</a>. اكتب رقم الهوية كنص حتى لا يحذف Excel الأصفار. أعمدة العنوان الاختيارية (city, neighborhood, landmark) تُستخدم للمستفيدين الجدد فقط، وأسماء المدينة والحي يجب أن تطابق المناطق المسجّلة.</p>
    <button class="btn btn-primary">رفع ومعاينة</button>
</form>
<div class="mb-6 flex flex-wrap gap-2">
    <a class="btn btn-light btn-sm" href="{{ route('admin.export.beneficiaries') }}">تصدير المستفيدين (CSV)</a>
    <span class="text-sm text-slate-500">تصدير حملة: من صفحة الحملة أو /admin/export/campaign/رقم-الحملة</span>
</div>
<h2 class="mb-2 font-bold">السجل</h2>
@forelse ($batches as $b)
    <a href="{{ route('admin.imports.show', $b->id) }}" class="mb-1 block rounded bg-white p-2 shadow hover:bg-slate-50">{{ $b->file_name }} · {{ \App\Support\Labels::get(\App\Support\Labels::IMPORT_TYPE, $b->type) }} · {{ ['preview' => 'معاينة', 'confirmed' => 'منفّذ', 'cancelled' => 'ملغى'][$b->status] }} · {{ substr((string) $b->created_at, 0, 16) }}</a>
@empty
    <p class="empty">لا توجد عمليات استيراد.</p>
@endforelse
@endsection
