@props(['variant' => 'primary', 'size' => null, 'href' => null, 'type' => 'submit'])
@php($cls = 'btn btn-' . $variant . ($size === 'sm' ? ' btn-sm' : ''))
@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $cls]) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $cls]) }}>{{ $slot }}</button>
@endif
