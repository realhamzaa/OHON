@props(['target', 'expiry' => false])
<span class="mt-1 flex flex-wrap gap-1" dir="auto">
    <button type="button" class="btn btn-light btn-sm" data-date-target="{{ $target }}" data-date-add="0d">{{ __('اليوم') }}</button>
    @if ($expiry)
        @foreach (['7d' => __('+7 أيام'), '30d' => __('+30 يومًا'), '3m' => __('+3 أشهر'), '6m' => __('+6 أشهر')] as $offset => $label)
            <button type="button" class="btn btn-light btn-sm" data-date-target="{{ $target }}" data-date-add="{{ $offset }}">{{ $label }}</button>
        @endforeach
    @endif
</span>
