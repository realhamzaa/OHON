@extends('layouts.app')
@section('title', 'التقارير')
@section('content')
<h1 class="mb-3 text-xl font-bold">التقارير</h1>
<div class="space-y-2">
    @foreach ($list as $key => $m)
        <a href="{{ route('admin.reports.show', $key) }}" class="block card !p-3 hover:bg-slate-50">{{ $m['title'] }}</a>
    @endforeach
</div>
<p class="mt-4 text-sm text-slate-600">للحصول على PDF: افتح التقرير ثم اضغط «طباعة» واختر «حفظ بصيغة PDF». للحصول على Excel: «تنزيل CSV» (يفتح مباشرة في Excel).</p>
@endsection
