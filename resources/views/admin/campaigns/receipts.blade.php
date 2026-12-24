@extends('layouts.app')
@section('title', \App\Support\LocalizedText::display('إيصالات التسليم'))
@section('content')
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <h1 class="text-xl font-bold">{{ \App\Support\LocalizedText::display('إيصالات التسليم') }} · {{ $campaign->name }}</h1>
    <a class="btn btn-light" href="{{ route('admin.campaigns.show', $campaign) }}">{{ \App\Support\LocalizedText::display('العودة إلى الحملة') }}</a>
</div>
<form method="GET" class="mb-4 flex flex-wrap items-end gap-2">
    <label class="grow">{{ __('مرجع الإيصال') }}
        <input name="receipt_id" value="{{ $filter }}" dir="ltr" class="mt-1 block w-full rounded border p-2">
    </label>
    <x-field name="from" type="date" :label="__('من تاريخ')" :value="$dates['from'] ?? null" />
    <x-field name="to" type="date" :label="__('إلى تاريخ')" :value="$dates['to'] ?? null" />
    <button class="btn btn-dark">{{ \App\Support\LocalizedText::display('بحث') }}</button>
</form>
<div class="space-y-3">
    @forelse ($receipts as $receipt)
        <article class="card archive-card space-y-2">
            <h2 class="font-semibold">{{ $receipt->recipient_name }} · {{ $receipt->center }}</h2>
            <p class="break-all text-sm text-slate-600"><bdi>{{ $receipt->public_reference ?: '—' }}</bdi> · <bdi>{{ substr((string) $receipt->created_at, 0, 16) }}</bdi>@if ($receipt->employee) · {{ $receipt->employee }}@endif</p>
            @if ($receipt->cancelled_at)
                <p class="text-red-800">{{ \App\Support\LocalizedText::display('تسليم ملغى') }} · <bdi>{{ substr((string) $receipt->cancelled_at, 0, 16) }}</bdi>@if ($receipt->canceller) · {{ $receipt->canceller }}@endif</p>
                <p>{{ \App\Support\LocalizedText::display('سبب الإلغاء') }} · {{ $receipt->cancel_reason }}</p>
            @else
                <details class="border-t pt-2">
                    <summary class="cursor-pointer text-red-800">{{ \App\Support\LocalizedText::display('إلغاء التسليم') }}</summary>
                    <form method="POST" action="{{ route('admin.campaigns.receipts.cancel', [$campaign, $receipt->id]) }}" class="mt-2 space-y-2" data-confirm="{{ __('تأكيد إلغاء التسليم') }}">
                        @csrf
                        <label class="block">{{ \App\Support\LocalizedText::display('سبب الإلغاء') }}
                            <textarea name="reason" required maxlength="500" rows="2" class="mt-1 block w-full rounded border p-2"></textarea>
                        </label>
                        <label class="flex items-center gap-2"><input type="checkbox" name="return_to_stock" value="1"> {{ \App\Support\LocalizedText::display('تأكدت من إعادة جميع الكميات المصروفة إلى المستودع') }}</label>
                        <button class="btn btn-danger">{{ \App\Support\LocalizedText::display('تأكيد إلغاء التسليم') }}</button>
                    </form>
                </details>
            @endif
        </article>
    @empty
        <p class="empty">{{ \App\Support\LocalizedText::display('لا توجد إيصالات مطابقة.') }}</p>
    @endforelse
</div>
<div class="mt-4">{{ $receipts->links() }}</div>
@endsection
