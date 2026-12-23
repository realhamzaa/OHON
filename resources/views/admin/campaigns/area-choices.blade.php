<ul class="{{ $parent !== '' ? 'ms-3 border-s ps-2' : 'space-y-1' }}">
    @foreach ($areaBranches->get($parent, []) as $area)
        <li>
            @if ($areaBranches->has($area->id))
                <div class="relative">
                    <input type="checkbox" name="area_ids[]" value="{{ $area->id }}"
                        class="absolute start-2 top-2" aria-label="{{ $area->displayName() }}"
                        @checked(isset($selectedAreas[$area->id]))>
                    <details class="group/area" @if (isset($openAreaGroups[$area->id])) open @endif>
                        <summary class="flex min-h-9 items-center justify-between gap-2 rounded py-1 pe-2 ps-9 font-medium">
                            <span dir="auto">{{ $area->displayName() }}</span>
                            <span aria-hidden="true" class="group-open/area:hidden">+</span>
                            <span aria-hidden="true" class="hidden group-open/area:inline">−</span>
                        </summary>
                        @include('admin.campaigns.area-choices', ['parent' => $area->id])
                    </details>
                </div>
            @else
                <label class="flex min-h-9 cursor-pointer items-center gap-2 rounded px-2 py-1">
                    <input type="checkbox" name="area_ids[]" value="{{ $area->id }}" @checked(isset($selectedAreas[$area->id]))>
                    <span dir="auto">{{ $area->displayName() }}</span>
                </label>
            @endif
        </li>
    @endforeach
</ul>
