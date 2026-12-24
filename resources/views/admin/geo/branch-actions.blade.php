        <div class="mt-3 space-y-2">
            <form class="flex gap-2" method="POST" action="{{ route('admin.geo.areas.reorder',$a) }}">
                @csrf
                <button name="direction" value="up" class="btn btn-light btn-sm">{{ __('نقل لأعلى') }}</button>
                <button name="direction" value="down" class="btn btn-light btn-sm">{{ __('نقل لأسفل') }}</button>
            </form>
            <details class="my-2">
                <summary class="cursor-pointer text-sm font-semibold">{{ \App\Support\LocalizedText::display('تعديل المنطقة') }}</summary>
                <form method="POST" action="{{ route('admin.geo.areas.update', $a) }}" class="my-2 grid gap-2 sm:grid-cols-2">
                    @csrf @method('PUT')
                    <label>{{ \App\Support\LocalizedText::display('الاسم بالعربية') }}<input class="block w-full" name="name" value="{{ $a->name }}" required maxlength="150"></label>
                    <label>{{ \App\Support\LocalizedText::display('الاسم بالإنجليزية') }}<input class="block w-full" name="name_en" dir="ltr" value="{{ $a->name_en }}" maxlength="150"></label>
                    <x-select name="level" :label="__('نوع المنطقة')" :options="$levels" :value="$a->level" required />
                    <label>{{ __('المنطقة الأم') }}
                        <select class="block w-full" name="parent_id">
                            <option value="">{{ __('بدون') }}</option>
                            @foreach ($areaOptions->where('id', '!=', $a->id) as $parent)
                                <option value="{{ $parent->id }}" @selected($parent->id === $a->parent_id)>{{ $parent->displayName() }}</option>
                            @endforeach
                            @if ($a->parent && !$areaOptions->contains('id', $a->parent_id))
                                <option value="{{ $a->parent_id }}" selected>{{ $a->parent->displayName() }}</option>
                            @endif
                        </select>
                    </label>
                    <label>{{ \App\Support\LocalizedText::display('الحالة') }}<select class="block w-full" name="is_active"><option value="1" @selected($a->is_active)>{{ \App\Support\LocalizedText::display('نشطة') }}</option><option value="0" @selected(! $a->is_active)>{{ \App\Support\LocalizedText::display('غير نشطة') }}</option></select></label>
                    <button class="btn btn-light justify-self-start">{{ \App\Support\LocalizedText::display('حفظ') }}</button>
                </form>
            </details>
            @if ($a->mergedInto)
                <p class="text-sm">{{ \App\Support\LocalizedText::display('مدمجة في') }} {{ $a->mergedInto->displayName() }}</p>
            @elseif ($a->children_count === 0)
                <details class="my-2">
                    <summary class="cursor-pointer text-sm font-semibold">{{ \App\Support\LocalizedText::display('دمج منطقة مكرّرة') }}</summary>
                    <form method="POST" action="{{ route('admin.geo.areas.merge', $a) }}" class="mt-2 flex flex-wrap gap-2" data-confirm="{!! \App\Support\LocalizedText::javascript('هل تريد دمج هذه المنطقة مع المنطقة المحددة؟') !!}">
                        @csrf
                        <label>{{ \App\Support\LocalizedText::display('المنطقة المعتمدة') }}
                            <select name="target_id" required>
                                <option value="">{{ \App\Support\LocalizedText::display('اختر منطقة') }}</option>
                                @foreach ($areaOptions->where('level', $a->level)->where('id', '!=', $a->id) as $target)
                                    <option value="{{ $target->id }}">{{ $target->displayName() }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button class="btn btn-light btn-sm">{{ \App\Support\LocalizedText::display('دمج') }}</button>
                    </form>
                </details>
            @endif
            <div class="my-1 text-sm">{{ \App\Support\LocalizedText::display('المراكز') }}: @forelse ($a->centers as $c){{ $c->name }}{{ $c->pivot->is_default ? \App\Support\LocalizedText::display(' (افتراضي)') : '' }}@if (! $loop->last){{ \App\Support\LocalizedText::display('،') }} @endif @empty - @endforelse</div>
            <form method="POST" action="{{ route('admin.geo.areas.centers', $a) }}" class="flex flex-wrap items-center gap-2">
                @csrf
                <select name="center_id" class="rounded border border-slate-300 bg-white p-1 text-sm">@foreach ($centers as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select>
                <label class="text-sm"><input type="checkbox" name="is_default" value="1"> {{ \App\Support\LocalizedText::display('افتراضي') }}</label>
                <button class="btn btn-light btn-sm">{{ \App\Support\LocalizedText::display('ربط') }}</button>
            </form>
        </div>
