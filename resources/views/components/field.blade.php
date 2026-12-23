@props(['name', 'label', 'type' => 'text', 'value' => null, 'required' => false, 'id' => null, 'expiry' => false, 'dateShortcuts' => true])
@php $id ??= $name; @endphp
<div>
    <label for="{{ $id }}" class="mb-1 block text-sm font-medium">{{ $label }}@if ($required)<span class="text-red-600" aria-hidden="true"> *</span>@endif</label>
    <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" @if ($type !== 'password') value="{{ old($name, $value) }}" @endif @required($required)
        @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror
        {{ $attributes->merge(['class' => 'w-full' . ($errors->has($name) ? ' border-red-500' : '')]) }}>
    @if ($type === 'date' && $dateShortcuts)<x-date-shortcuts :target="$id" :expiry="$expiry" />@endif
    @error($name)<p id="{{ $name }}-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
</div>
