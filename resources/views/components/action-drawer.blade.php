@props(['label', 'open' => false])
<details {{ $attributes->class(['card', 'action-drawer']) }} @if ($open) open @endif>
    <summary>{{ $label }}</summary>
    <div class="action-body">{{ $slot }}</div>
</details>
