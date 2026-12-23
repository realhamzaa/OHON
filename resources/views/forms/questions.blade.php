@php
    $english = app()->isLocale('en');
    $address = app(\App\Modules\Geo\Services\AddressService::class);
    $geoNodes = in_array('geography', array_column($fields, 'type'), true)
        ? $address->tree($form->organization_id) : collect();
@endphp
@foreach ($fields as $field)
    @php
        $key = $field['key'];
        $name = 'answers['.$key.']';
        $label = $english && $field['label_en'] ? $field['label_en'] : $field['label'];
        $old = old('answers.'.$key, $answers[$key] ?? null);
        $choices = $field['type'] === 'boolean'
            ? [['value'=>'yes','label'=>__('نعم'),'label_en'=>''],['value'=>'no','label'=>__('لا'),'label_en'=>'']]
            : $field['options'];
    @endphp
    @if ($field['type'] === 'geography')
        <fieldset class="space-y-2">
            <legend class="font-semibold">{{ $label }}@if ($field['required']) <span class="text-red-700">*</span>@endif</legend>
            <x-address-fields :nodes="$geoNodes" :name="$name" :path="$address->path($form->organization_id, $answers[$key]['id'] ?? null)" :uid="'field-'.$key" :with-line="false" :required="$field['required']" />
        </fieldset>
    @elseif ($field['type'] === 'date')
        <x-field :name="$name" :id="'field-'.$key" :label="$label" type="date" :value="$old" :required="$field['required']" />
    @elseif (in_array($field['type'],['multi','radio']))
        <fieldset class="space-y-2">
            <legend class="font-semibold">{{ $label }}@if ($field['required']) <span class="text-red-700">*</span>@endif</legend>
            @foreach ($choices as $choice)
                <label class="flex items-center gap-2">
                    @if ($field['type'] === 'multi')
                        <input name="{{ $name }}[]" type="checkbox" value="{{ $choice['value'] }}" @checked(in_array($choice['value'], (array) $old, true))>
                    @else
                        <input name="{{ $name }}" type="radio" value="{{ $choice['value'] }}" @checked($old === $choice['value']) @required($field['required'])>
                    @endif
                    {{ $english && $choice['label_en'] ? $choice['label_en'] : $choice['label'] }}
                </label>
            @endforeach
        </fieldset>
    @else
        <label class="block">{{ $label }}@if ($field['required']) <span class="text-red-700">*</span>@endif
            @if (in_array($field['type'],['select','boolean']))
                <select name="{{ $name }}" class="mt-1 w-full" @required($field['required'])>
                    <option value="">—</option>
                    @foreach ($choices as $choice)<option value="{{ $choice['value'] }}" @selected($old === $choice['value'])>{{ $english && $choice['label_en'] ? $choice['label_en'] : $choice['label'] }}</option>@endforeach
                </select>
            @elseif ($field['type'] === 'textarea')
                <textarea name="{{ $name }}" class="mt-1 w-full" @required($field['required'])>{{ $old }}</textarea>
            @else
                <input name="{{ $name }}" class="mt-1 w-full" type="{{ ['number'=>'number','date'=>'date','phone'=>'tel'][$field['type']] ?? 'text' }}"
                    @if ($field['type']==='number') step="any" @endif
                    @if (in_array($field['type'],['national_id','beneficiary','phone'])) dir="ltr" @endif
                    value="{{ $old }}" @required($field['required'])>
            @endif
        </label>
    @endif
    @error('answers.'.$key)<p class="text-sm text-red-700">{{ $message }}</p>@enderror
@endforeach
