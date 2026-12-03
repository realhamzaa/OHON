@extends('layouts.app')
@section('title', 'القوائم المحفوظة')
@section('content')
<h1 class="mb-3 text-xl font-bold">القوائم المحفوظة</h1>
<form method="POST" action="{{ route('admin.lists.store') }}" class="mb-4 space-y-2 card">@csrf
    <x-field name="name" label="اسم القائمة" required /><x-field name="source" label="المصدر" />
    <button class="btn btn-primary">إنشاء</button>
    <p class="text-sm text-slate-500">لإضافة مستفيدين: استورد ملف أرقام هوية من «الاستيراد» بنوع قائمة.</p></form>
@forelse ($lists as $l)
    <div class="mb-2 card !p-3"><b>{{ $l->name }}</b> <span class="text-sm text-slate-500">{{ $l->source }}</span>
        <div class="mt-1 flex flex-wrap gap-2">
        @foreach ($versions[$l->id] ?? [] as $v)
            <a class="rounded bg-slate-100 px-2 py-1 text-sm" href="{{ route('admin.lists.show', $v->id) }}">نسخة {{ $v->version_no }} · {{ ['draft' => 'مسودة', 'pending' => 'بانتظار الموافقة', 'approved' => 'معتمدة'][$v->status] }}</a>
        @endforeach
        </div></div>
@empty
    <p class="empty">لا توجد قوائم.</p>
@endforelse
@endsection
