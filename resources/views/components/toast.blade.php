@props(['type' => 'success'])
@php($cls = ['success' => 'border-emerald-300 bg-emerald-50 text-emerald-900', 'error' => 'border-red-300 bg-red-50 text-red-900', 'info' => 'border-sky-300 bg-sky-50 text-sky-900'][$type] ?? 'border-emerald-300 bg-emerald-50 text-emerald-900')
{{-- Shown at once without JavaScript; app.js moves it into the toast area and dismisses it after a few seconds. --}}
<div data-toast data-type="{{ $type }}" role="status" class="toast-static mb-4 flex items-start justify-between gap-3 rounded-xl border p-3 {{ $cls }}">
    <span>{{ $type === 'error' ? '✖' : '✔' }} {{ $slot }}</span>
    <button type="button" onclick="this.parentElement.remove()" aria-label="{{ \App\Support\LocalizedText::display('إغلاق') }}">✕</button>
</div>
