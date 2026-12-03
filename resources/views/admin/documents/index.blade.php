@extends('layouts.app')
@section('title', 'الوثائق الرسمية')
@section('width', 'max-w-5xl')
@section('content')
<h1 class="mb-3 text-xl font-bold">الوثائق الرسمية</h1>
<form method="GET" class="mb-3 flex flex-wrap gap-2">
    <select name="type"><option value="">كل الأنواع</option>@foreach (config('ohon.documents.types') as $k => $n)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $n }}</option>@endforeach</select>
    <select name="status"><option value="">كل الحالات</option>@foreach (['issued' => 'صادرة', 'cancelled' => 'ملغاة', 'replaced' => 'مستبدلة'] as $k => $n)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $n }}</option>@endforeach</select>
    <button class="btn btn-dark btn-sm">تطبيق</button>
</form>
<div class="overflow-x-auto card !p-0 mb-6">
<table class="w-full text-sm"><thead class="bg-slate-100"><tr><th class="p-2 text-right">الرقم</th><th class="p-2 text-right">العنوان</th><th class="p-2 text-right">التاريخ</th><th class="p-2 text-right">الحالة</th></tr></thead><tbody>
@forelse ($docs as $d)
<tr class="border-t"><td class="p-2" dir="ltr"><a class="underline" href="{{ route('admin.documents.show', $d->id) }}">{{ $d->number }}</a></td><td class="p-2">{{ $d->title }}</td><td class="p-2" dir="ltr">{{ substr((string) $d->issued_at, 0, 10) }}</td>
<td class="p-2">{{ ['issued' => 'صادرة', 'cancelled' => 'ملغاة', 'replaced' => 'مستبدلة'][$d->status] }}</td></tr>
@empty<tr><td colspan="4" class="p-3 text-slate-500">لا توجد وثائق بعد.</td></tr>@endforelse
</tbody></table></div>
{{ $docs->links() }}

<div class="grid gap-4 md:grid-cols-2">
    <div class="card">
        <h2 class="mb-2 font-bold">إصدار وثيقة من تقرير</h2>
        <form method="POST" action="{{ route('admin.documents.report') }}" class="flex gap-2">@csrf
            <select name="key" class="flex-1">@foreach ($reports as $k => $m)<option value="{{ $k }}">{{ $m['title'] }}</option>@endforeach</select>
            <button class="btn btn-primary btn-sm">إصدار</button></form>
        <p class="mt-1 text-xs text-slate-500">للتقارير ذات الفلاتر افتح التقرير نفسه واضغط «إصدار وثيقة رسمية».</p>
    </div>
    <div class="card">
        <h2 class="mb-2 font-bold">إصدار وثيقة حدث / محضر</h2>
        <form method="POST" action="{{ route('admin.documents.event') }}" class="space-y-2">@csrf
            <input name="title" placeholder="العنوان" class="w-full" required>
            <textarea name="body" rows="3" placeholder="النص" class="w-full" required></textarea>
            <button class="btn btn-primary btn-sm">إصدار</button></form>
    </div>
</div>
<div class="card mt-4">
    <h2 class="mb-2 font-bold">إيصال تسليم (آخر العمليات)</h2>
    @forelse ($receipts as $x)
        <form method="POST" action="{{ route('admin.documents.delivery', $x->id) }}" class="flex items-center justify-between border-t py-1 text-sm">@csrf
            <span>{{ $x->recipient_name }} · {{ $x->campaign }} · <span dir="ltr">{{ substr((string) $x->created_at, 0, 16) }}</span></span><button class="btn btn-light btn-sm">إصدار إيصال</button></form>
    @empty<p class="text-sm text-slate-500">لا توجد عمليات تسليم.</p>@endforelse
</div>
@endsection
