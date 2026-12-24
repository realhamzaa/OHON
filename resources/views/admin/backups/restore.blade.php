@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('استعادة نسخة احتياطية'))
@section('content')
<h1 class="mb-3 text-xl font-bold text-red-800">{{ \App\Support\LocalizedText::display('استعادة نسخة احتياطية') }}</h1>
<div class="card space-y-3">
    <div class="rounded-lg bg-red-50 p-3 text-sm text-red-900">
        <b>{{ \App\Support\LocalizedText::display('تحذير') }}:</b> {{ \App\Support\LocalizedText::display('ستُستبدل كل البيانات الحالية (كل المنظمات) ببيانات النسخة المؤرخة') }} <span dir="ltr">{{ substr((string) $b->started_at, 0, 16) }}</span>. {{ \App\Support\LocalizedText::display('أي شيء أُدخل بعدها سيضيع من القاعدة.') }}
        {{ \App\Support\LocalizedText::display('قبل التنفيذ سيُنشأ تلقائياً نسخة أمان بالحالة الحالية (إذا فشلت تتوقف الاستعادة)، ثم يُفحص ملف النسخة. بعد النجاح سيتم تسجيل خروج الجميع.') }}
    </div>
    @if ($driver !== 'pgsql')<p class="text-sm text-amber-800">{{ \App\Support\LocalizedText::display('قاعدة البيانات الحالية ليست') }} PostgreSQL{{ \App\Support\LocalizedText::display('، لذلك قد لا تعمل الاستعادة هنا.') }}</p>@endif
    <form method="POST" action="{{ route('admin.backups.restore.do', $b->id) }}" class="space-y-3">@csrf
        <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="ack" value="1" required> {{ \App\Support\LocalizedText::display('أفهم أن البيانات الحالية سيتم استبدالها وأنني أحتفظ بنسخة أمان.') }}</label>
        <div><label class="mb-1 block text-sm font-medium">{{ \App\Support\LocalizedText::display('اكتب كلمة') }} «{{ $word }}» {{ \App\Support\LocalizedText::display('للتأكيد') }}</label><input name="confirm" class="w-full" autocomplete="off" required></div>
        <div><label class="mb-1 block text-sm font-medium">{{ \App\Support\LocalizedText::display('كلمة مرورك') }}</label><input type="password" name="password" class="w-full" required></div>
        <div class="flex gap-2"><button class="btn btn-danger">{{ \App\Support\LocalizedText::display('تنفيذ الاستعادة') }}</button><a class="btn btn-light" href="{{ route('admin.backups.index') }}">{{ \App\Support\LocalizedText::display('رجوع') }}</a></div>
    </form>
</div>
@endsection
