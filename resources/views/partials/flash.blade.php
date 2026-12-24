@if (session('ok'))
    <x-toast type="success">{{ \App\Support\LocalizedText::display(session('ok')) }}</x-toast>
@endif
@if (session('error'))
    <x-toast type="error">{{ \App\Support\LocalizedText::display(session('error')) }}</x-toast>
@endif
@if ($errors->any() && ! request()->routeIs('login', 'password.change'))
    <x-alert type="error" title="{{ \App\Support\LocalizedText::display('يرجى تصحيح التالي') }}:">
        <ul class="list-disc pe-5">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </x-alert>
@endif
