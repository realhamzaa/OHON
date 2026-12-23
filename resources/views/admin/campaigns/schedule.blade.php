<x-action-drawer :label="__('جدولة التوزيع')" :open="$errors->hasAny(['dates', 'dates.*', 'daily_capacity'])">
    <form method="POST" action="{{ route('admin.campaigns.assignments.generate', $c) }}" class="space-y-3" data-schedule-form>
        @csrf
        <p class="text-sm">{{ __('يُحدَّد المركز حسب العنوان، ثم تُملأ الأيام بالترتيب حسب السعة اليومية لكل مركز.') }}</p>
        <fieldset class="space-y-2">
            <legend class="mb-2 font-medium">{{ __('أيام التوزيع') }}</legend>
            <div class="space-y-2" data-schedule-dates>
                @foreach ((array) old('dates', ['']) ?: [''] as $date)
                    <div class="flex items-center gap-2" data-schedule-date>
                        <input name="dates[]" type="date" value="{{ is_string($date) ? $date : '' }}"
                            aria-label="{{ __('يوم التوزيع') }}" class="grow" required>
                        @unless ($loop->first)<button type="button" class="btn btn-light btn-sm" data-remove-date>{{ __('إزالة') }}</button>@endunless
                    </div>
                @endforeach
            </div>
            <template data-schedule-template>
                <div class="flex items-center gap-2" data-schedule-date>
                    <input name="dates[]" type="date" aria-label="{{ __('يوم التوزيع') }}" class="grow" required>
                    <button type="button" class="btn btn-light btn-sm" data-remove-date>{{ __('إزالة') }}</button>
                </div>
            </template>
            <button type="button" class="btn btn-light btn-sm" data-add-date>{{ __('إضافة يوم') }}</button>
            @foreach (array_merge($errors->get('dates'), ...array_values($errors->get('dates.*'))) as $message)
                <p class="text-sm text-red-700">{{ $message }}</p>
            @endforeach
        </fieldset>
        @include('admin.campaigns.early-delivery')
        <x-field name="daily_capacity" type="number" :label="__('أقصى عدد استحقاقات لكل مركز يوميًا')" min="1" max="100000" required />
        <button class="btn btn-primary">{{ __('جدولة تلقائية') }}</button>
    </form>
</x-action-drawer>
