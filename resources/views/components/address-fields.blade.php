@props(['nodes', 'path' => [], 'line' => null, 'uid' => 'addr', 'name' => 'geo_path', 'withLine' => true, 'lineRequired' => false, 'required' => false])
@php
    $selected = old(str_replace(['[', ']'], ['.', ''], $name), $path) ?: [];
    $levels = max(1, $nodes->max('depth') ?: 1);
@endphp
<div class="space-y-3" data-geography>
    @if ($nodes->isNotEmpty())
        <div class="grid gap-3 sm:grid-cols-3">
            @for ($depth = 1; $depth <= $levels; $depth++)
                <div data-geo-step @if ($depth > 1 && !isset($selected[$depth - 2])) hidden @endif>
                    <label for="{{ $uid }}-{{ $depth }}" data-geo-label class="mb-1 block text-sm font-medium">{{ $depth === 1 ? __('الموقع') : __('موقع فرعي') }}</label>
                    <select id="{{ $uid }}-{{ $depth }}" name="{{ $name }}[]" class="w-full" @required($depth === 1 && $required)>
                        <option value="">{{ __('اختر') }}</option>
                        @foreach ($nodes->where('depth', $depth) as $node)
                            <option value="{{ $node['id'] }}" data-parent="{{ $node['parent'] }}" data-level="{{ $node['level'] }}" @selected(($selected[$depth - 1] ?? null) === $node['id'])>{{ $node['name'] }}</option>
                        @endforeach
                    </select>
                </div>
            @endfor
        </div>
    @endif
    @if ($withLine)
        <x-field name="address_line" :id="$uid.'-line'" :required="$lineRequired" :label="__('العنوان التفصيلي')" :value="$line" maxlength="500" />
    @endif
</div>
