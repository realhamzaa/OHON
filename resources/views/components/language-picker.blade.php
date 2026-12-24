<nav aria-label="Language / اللغة" class="language-picker">
    <a href="{{ request()->fullUrlWithQuery(['lang' => 'ar']) }}" lang="ar" title="العربية" @if (app()->isLocale('ar')) aria-current="true" @endif>ع<span class="sr-only">ربية</span></a>
    <a href="{{ request()->fullUrlWithQuery(['lang' => 'en']) }}" lang="en" title="English" @if (app()->isLocale('en')) aria-current="true" @endif>EN<span class="sr-only"> English</span></a>
</nav>
