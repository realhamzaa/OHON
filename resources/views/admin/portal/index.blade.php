@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('طلبات البوابة'))
@section('width', 'max-w-5xl')
@section('content')
<x-page-heading :title="\App\Support\LocalizedText::display('طلبات بوابة المستفيدين')" />
<p class="mb-3 text-sm text-slate-600">{{ \App\Support\LocalizedText::display('وضع البوابة الحالي') }}: {{ ['off' => \App\Support\LocalizedText::display('مغلقة'), 'online' => \App\Support\LocalizedText::display('عامة'), 'lan' => \App\Support\LocalizedText::display('شبكة محلية فقط')][$mode] }} ({{ \App\Support\LocalizedText::display('يُضبط من ملف') }} .env).</p>
<form method="GET" class="card filter-bar mb-3">
    <input type="hidden" name="status" value="{{ $status }}">
    @if (isset($filters['form']))<input type="hidden" name="form" value="{{ $filters['form'] }}">@endif
    <x-field name="q" :label="__('الاسم أو رقم الهوية')" :value="$filters['q'] ?? null" />
    <x-select name="type" :label="__('نوع الطلب')" :value="$filters['type'] ?? null" :options="['register'=>__('تسجيل جديد'),'update'=>__('تحديث بيانات')]" :placeholder="__('الكل')" />
    <button class="btn btn-primary">{{ __('بحث') }}</button>
</form>
<div class="mb-3 flex gap-2">@foreach (['pending' => \App\Support\LocalizedText::display('قيد المراجعة'), 'approved' => \App\Support\LocalizedText::display('مقبولة'), 'rejected' => \App\Support\LocalizedText::display('مرفوضة')] as $k => $n)<a href="{{ route('admin.portal.index',array_replace($filters,['status'=>$k])) }}" class="btn btn-sm {{ $status === $k ? 'btn-dark' : 'btn-light' }}">{{ $n }}</a>@endforeach</div>
@forelse ($rows as $q)
<a href="{{ route('admin.portal.show', $q->id) }}" class="card mb-2 block hover:bg-emerald-50">
    <b>{{ $q->full_name }}</b> <span class="text-sm text-slate-500" dir="ltr">{{ $q->national_id }}</span>
    <span class="text-sm">· {{ $q->type === 'register' ? \App\Support\LocalizedText::display('تسجيل جديد') : \App\Support\LocalizedText::display('تحديث بيانات') }} · {{ $q->form_id ? __('نموذج تسجيل المستفيد') : ($q->source === 'lan' ? \App\Support\LocalizedText::display('نموذج محلي') : \App\Support\LocalizedText::display('بوابة')) }} · <span dir="ltr">{{ substr((string) $q->created_at, 0, 16) }}</span></span></a>
@empty<p class="empty">{{ \App\Support\LocalizedText::display('لا توجد طلبات.') }}</p>@endforelse
{{ $rows->links() }}
@endsection
