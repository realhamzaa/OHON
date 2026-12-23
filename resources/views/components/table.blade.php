@props(['stack' => false])
{{-- stack: on phones each row becomes a card; give each <td> a data-label. --}}
<div class="data-panel"><table {{ $attributes->merge(['class' => 'w-full text-start text-sm' . ($stack ? ' table-stack' : '')]) }}>{{ $slot }}</table></div>
