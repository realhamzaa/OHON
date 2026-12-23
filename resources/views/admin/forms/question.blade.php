<fieldset class="grid gap-3 rounded border border-slate-200 p-3 sm:grid-cols-2" data-question>
    <label>{{ __('السؤال بالعربية') }}<input class="mt-1 w-full" name="fields[{{ $index }}][label]" value="{{ $question['label'] ?? '' }}" maxlength="160" required></label>
    <label>{{ __('السؤال بالإنجليزية') }}<input class="mt-1 w-full" name="fields[{{ $index }}][label_en]" value="{{ $question['label_en'] ?? '' }}" maxlength="160" dir="ltr"></label>
    <label>{{ __('نوع الحقل') }}<select class="mt-1 block w-full" name="fields[{{ $index }}][type]" data-question-type>
        @foreach ($labels as $type=>$label)<option value="{{ $type }}" @selected(($question['type'] ?? 'text') === $type)>{{ __($label) }}</option>@endforeach
    </select></label>
    <label class="flex items-center gap-2"><input type="checkbox" name="fields[{{ $index }}][required]" value="1" @checked($question['required'] ?? false)>{{ __('حقل إلزامي') }}</label>
    <label class="sm:col-span-2" data-options-label>{{ __('خيار لكل سطر. افصل العربية والإنجليزية بعلامة |') }}<textarea class="mt-1 w-full" name="fields[{{ $index }}][options]" rows="2">{{ $question['options'] ?? '' }}</textarea></label>
    <div class="flex flex-wrap gap-2 sm:col-span-2">
        <button type="button" data-question-up class="btn btn-light btn-sm">{{ __('نقل لأعلى') }}</button>
        <button type="button" data-question-down class="btn btn-light btn-sm">{{ __('نقل لأسفل') }}</button>
        <button type="button" data-remove-question class="btn btn-light btn-sm">{{ __('إزالة') }}</button>
    </div>
</fieldset>
