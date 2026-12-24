@props(['label', 'value', 'tone' => 'default', 'mark' => null])
<div {{ $attributes->class(['metric-tile', 'metric-' . $tone]) }}>
    <div class="metric-label">{{ $label }}</div>
    <div class="metric-value"><bdi>{{ $value }}</bdi></div>
    @if ($mark)<span class="metric-mark" aria-hidden="true">{{ $mark }}</span>@endif
</div>
