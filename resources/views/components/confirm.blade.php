@props(['action', 'message' => \App\Support\LocalizedText::display('هل أنت متأكد؟'), 'method' => 'POST', 'label' => \App\Support\LocalizedText::display('تنفيذ'), 'variant' => 'danger'])
{{-- A form that asks first. The server still checks permission on the request. --}}
<form method="POST" action="{{ $action }}" data-confirm="{{ $message }}" class="inline">
    @csrf
    @if (strtoupper($method) !== 'POST')@method($method)@endif
    <button class="btn btn-{{ $variant }} btn-sm">{{ $label }}</button>
</form>
