@props(['name', 'label', 'type' => 'text', 'value' => null, 'required' => false])
<div>
    <label for="{{ $name }}" class="mb-1 block text-sm font-medium">{{ $label }}</label>
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" value="{{ old($name, $value) }}" @required($required)
        {{ $attributes->merge(['class' => 'w-full rounded border border-slate-300 bg-white p-2']) }}>
</div>
