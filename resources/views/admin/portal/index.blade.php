@extends('layouts.app')
@section('title', 'طلبات البوابة')
@section('width', 'max-w-5xl')
@section('content')
<h1 class="mb-1 text-xl font-bold">طلبات بوابة المستفيدين</h1>
<p class="mb-3 text-sm text-slate-600">وضع البوابة الحالي: {{ ['off' => 'مغلقة', 'online' => 'عامة', 'lan' => 'شبكة محلية فقط'][$mode] }} (يُضبط من ملف .env).</p>
<div class="mb-3 flex gap-2">@foreach (['pending' => 'قيد المراجعة', 'approved' => 'مقبولة', 'rejected' => 'مرفوضة'] as $k => $n)<a href="?status={{ $k }}" class="btn btn-sm {{ $status === $k ? 'btn-dark' : 'btn-light' }}">{{ $n }}</a>@endforeach</div>
@forelse ($rows as $q)
<a href="{{ route('admin.portal.show', $q->id) }}" class="card mb-2 block hover:bg-emerald-50">
    <b>{{ $q->full_name }}</b> <span class="text-sm text-slate-500" dir="ltr">{{ $q->national_id }}</span>
    <span class="text-sm">· {{ $q->type === 'register' ? 'تسجيل جديد' : 'تحديث بيانات' }} · {{ $q->source === 'lan' ? 'نموذج محلي' : 'بوابة' }} · <span dir="ltr">{{ substr((string) $q->created_at, 0, 16) }}</span></span></a>
@empty<p class="empty">لا توجد طلبات.</p>@endforelse
{{ $rows->links() }}
@endsection
