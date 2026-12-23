@props(['items'])
<nav aria-label="{{ __('مسار الصفحة') }}" class="breadcrumbs">
    <ol>
        @foreach ($items as $item)
            <li>
                @unless ($loop->first)<span class="crumb-divider" aria-hidden="true"></span>@endunless
                @if ($item['url'] && ! $loop->last)
                    <a href="{{ $item['url'] }}">{{ __($item['label']) }}</a>
                @else
                    <span @if ($loop->last) aria-current="page" @endif>{{ __($item['label']) }}</span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
