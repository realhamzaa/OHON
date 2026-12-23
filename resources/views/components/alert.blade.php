@props(['type' => 'info', 'title' => null])
@php($cls = ['success' => 'border-emerald-200 bg-emerald-50 text-emerald-900', 'error' => 'border-red-200 bg-red-50 text-red-900', 'warning' => 'border-amber-200 bg-amber-50 text-amber-900', 'info' => 'border-sky-200 bg-sky-50 text-sky-900'][$type] ?? 'border-sky-200 bg-sky-50 text-sky-900')
<div {{ $attributes->merge(['class' => "mb-4 rounded-xl border p-3 $cls", 'role' => $type === 'error' ? 'alert' : 'status']) }}>
    @if ($title)<div class="mb-1 font-semibold">{{ $title }}</div>@endif
    {{ $slot }}
</div>
