@props(['name', 'label', 'type' => 'text', 'value' => null, 'required' => false])
<div>
    <label for="{{ $name }}" class="mb-1 block text-sm font-medium">{{ $label }}@if ($required)<span class="text-red-600" aria-hidden="true"> *</span>@endif</label>
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" value="{{ old($name, $value) }}" @required($required)
        {{ $attributes->merge(['class' => 'w-full' . ($errors->has($name) ? ' border-red-500' : '')]) }}>
    @error($name)<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
</div>
