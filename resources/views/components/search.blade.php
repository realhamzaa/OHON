@props(['action' => '', 'name' => 'q', 'placeholder' => \App\Support\LocalizedText::display('بحث')])
<form method="GET" action="{{ $action }}" role="search" class="flex gap-2" data-no-loading>
    <input type="search" name="{{ $name }}" value="{{ request($name) }}" placeholder="{{ $placeholder }}" class="min-w-0 flex-1" aria-label="{{ $placeholder }}">
    <button class="btn btn-primary">{{ \App\Support\LocalizedText::display('بحث') }}</button>
</form>
