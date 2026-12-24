@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('تم استلام الطلب'))
@section('content')
<div class="card text-center">
    <h1 class="mb-2 text-xl font-bold text-emerald-800">✔ {{ \App\Support\LocalizedText::display('تم استلام طلبك') }}</h1>
    <p class="mb-2">{{ \App\Support\LocalizedText::display('احتفظ برمز المتابعة، ستحتاجه مع رقم هويتك لمعرفة حالة الطلب') }}:</p>
    <div class="my-3 text-2xl font-extrabold tracking-widest" dir="ltr">{{ $code }}</div>
    <a href="{{ route('portal.track') }}" class="btn btn-dark">{{ \App\Support\LocalizedText::display('متابعة الطلب') }}</a>
</div>
@endsection
