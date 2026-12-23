@extends('layouts.app', ['standalone' => true])
@section('title', __('مراجعة قبل الإرسال'))
@section('width','max-w-3xl')
@section('content')
<x-page-heading :title="__('مراجعة قبل الإرسال')" />
<section class="card space-y-3">
    <p>{{ __('رقم الهوية') }} · <bdi dir="ltr">{{ $identity }}</bdi></p>
    @include('forms.registration-comparison',['addresses'=>app(\App\Modules\Geo\Services\AddressService::class)])
    <div class="flex flex-wrap gap-2">
        <a class="btn btn-light" href="{{ route('forms.registration.show',[$form->id,$step]) }}">{{ __('تعديل البيانات قبل الإرسال') }}</a>
        <form method="POST" action="{{ route('forms.registration.store',[$form->id,$step]) }}">
            @csrf
            <input type="hidden" name="review_token" value="{{ $token }}">
            <button class="btn btn-primary" name="submit_proposal" value="1">{{ __('تأكيد وإرسال للمراجعة') }}</button>
        </form>
    </div>
</section>
@endsection
