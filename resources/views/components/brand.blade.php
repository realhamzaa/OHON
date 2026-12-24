@props(['href' => '/', 'wordmark' => true])
<a href="{{ $href }}" {{ $attributes->class(['ohon-brand']) }} aria-label="OHON">
    <span class="brand-symbol" aria-hidden="true"><i></i><i></i><i></i><i></i></span>
    @if ($wordmark)<span class="brand-word" dir="ltr">OHON<span>.</span></span>@endif
</a>
