@extends('layouts.app')
@section('title', __(\App\Support\LocalizedText::display('ملفات التصدير')))
@section('content')
<x-page-heading :title="__('ملفات التصدير')" />
<p class="mb-4">{{ __('تُجهّز الملفات في الخلفية وتبقى متاحة لمدة ٢٤ ساعة.') }}</p>
<a class="btn btn-light mb-4" href="{{ request()->fullUrl() }}">{{ __('تحديث الحالة') }}</a>
<x-table>
    <thead><tr><th>{{ __('النوع') }}</th><th>{{ __('الصيغة') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('الملف') }}</th></tr></thead>
    <tbody>
        @forelse ($exports as $export)
            <tr>
                <td>{{ $export->scope === 'campaign' ? __(\App\Support\LocalizedText::display('الحملة')) : __(\App\Support\LocalizedText::display('المستفيدون')) }}</td>
                <td><bdi>{{ strtoupper($export->format) }}</bdi></td>
                <td>
                    @if ($export->status === 'pending'){{ __('قيد التجهيز') }}
                    @elseif ($export->status === 'failed'){{ __('تعذّر التصدير. أعد إرسال الطلب.') }}
                    @elseif ($export->status === 'expired' || $export->finished_at < now()->subDay()->toDateTimeString()){{ __('انتهت صلاحية الملف') }}
                    @else{{ __('جاهز للتنزيل') }}@endif
                </td>
                <td>
                    @if ($export->status === 'ready' && $export->finished_at >= now()->subDay()->toDateTimeString())
                        <a href="{{ route(request()->routeIs('center.*') ? 'center.exports.download' : 'admin.exports.download', $export->id) }}" class="btn btn-primary btn-sm">{{ __('تنزيل') }}</a>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="4">{{ __('لا توجد طلبات تصدير.') }}</td></tr>
        @endforelse
    </tbody>
</x-table>
{{ $exports->links() }}
@endsection
