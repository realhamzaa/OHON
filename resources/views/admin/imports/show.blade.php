@extends('layouts.app')
@section('title', 'معاينة الاستيراد')
@section('width', 'max-w-5xl')
@section('content')
@php($ar = ['new' => 'جديد', 'exists_same' => 'موجود ومطابق', 'exists_diff' => 'موجود باختلافات', 'duplicate_in_file' => 'مكرر في الملف', 'invalid' => 'غير صالح', 'matched' => 'مطابق', 'unmatched' => 'غير موجود'])
<h1 class="mb-1 text-xl font-bold">{{ $b->file_name }}</h1>
<p class="mb-3 text-sm text-slate-600">{{ ['preview' => 'معاينة (لم يُكتب شيء بعد)', 'confirmed' => 'تم التنفيذ', 'cancelled' => 'ملغى'][$b->status] }}
    @foreach ($counts as $k => $n)@if ($k !== 'result') · {{ $ar[$k] ?? $k }}: {{ $n }}@endif @endforeach</p>
<div class="mb-3 flex gap-2"><a class="btn btn-light btn-sm" href="{{ route('admin.imports.errors', $b->id) }}">تنزيل تقرير الأخطاء</a></div>

<form method="POST" action="{{ route('admin.imports.confirm', $b->id) }}">@csrf
<div class="overflow-x-auto card !p-0">
<table class="w-full text-sm">
    <thead class="bg-slate-100"><tr><th class="p-2 text-right">سطر</th><th class="p-2 text-right">رقم الهوية</th><th class="p-2 text-right">الحالة</th><th class="p-2 text-right">التفاصيل</th>@if ($b->status === 'preview' && $b->type === 'beneficiaries')<th class="p-2">تحديث؟</th>@endif</tr></thead>
    <tbody>
    @foreach ($rows as $r)
        @php($diff = $r->diff ? json_decode($r->diff, true) : [])
        <tr class="border-t"><td class="p-2">{{ $r->line }}</td><td class="p-2" dir="ltr">{{ $r->national_id }}</td><td class="p-2">{{ $ar[$r->status] ?? $r->status }}</td>
            <td class="p-2">{{ $r->message }} @foreach ($diff as $f => $d)<div>{{ $f }}: «{{ $d['old'] }}» ← «{{ $d['new'] }}»</div>@endforeach</td>
            @if ($b->status === 'preview' && $b->type === 'beneficiaries')<td class="p-2 text-center">@if ($r->status === 'exists_diff')<input type="checkbox" name="update[]" value="{{ $r->id }}">@endif</td>@endif</tr>
    @endforeach
    </tbody>
</table>
</div>
@if ($b->status === 'preview')
    @if ($b->type === 'list')<div class="mt-3"><x-field name="list_name" label="اسم القائمة" /></div>@endif
    <div class="mt-3 flex gap-2"><button class="btn btn-primary">تأكيد التنفيذ</button></div>
@endif
</form>
@if ($b->status === 'preview')
<form method="POST" action="{{ route('admin.imports.cancel', $b->id) }}" class="mt-2">@csrf<button class="btn btn-light">إلغاء</button></form>
@endif
<p class="mt-3 text-sm text-slate-500">الصفوف المختلفة عن بيانات موجودة لا تُحدَّث إلا إذا علّمتها بنفسك.</p>
@endsection
