@props(['href'])
<a href="{{ $href }}" {{ $attributes->merge(['class'=>'btn btn-light btn-sm']) }} data-parent-back>{{ __('رجوع') }}</a>
