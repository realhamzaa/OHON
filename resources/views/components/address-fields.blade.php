@props(['cities', 'neighborhoods', 'centers' => [], 'cityId' => null, 'neighborhoodId' => null, 'line' => null, 'uid' => 'addr'])
<div class="space-y-3" data-address="{{ $uid }}">
    <div class="grid gap-3 sm:grid-cols-2">
        <div>
            <label for="{{ $uid }}-city" class="mb-1 block text-sm font-medium">١. المدينة / المنطقة</label>
            <select id="{{ $uid }}-city" name="city_id" class="w-full">
                <option value="">-- اختر --</option>
                @foreach ($cities as $c)<option value="{{ $c->id }}" @selected(old('city_id', $cityId) === $c->id)>{{ $c->name }}</option>@endforeach
            </select>
        </div>
        <div>
            <label for="{{ $uid }}-nbh" class="mb-1 block text-sm font-medium">٢. الحي</label>
            <select id="{{ $uid }}-nbh" name="neighborhood_id" class="w-full">
                <option value="">-- اختر --</option>
                @foreach ($neighborhoods as $n)<option value="{{ $n->id }}" data-parent="{{ $n->parent_id }}" @selected(old('neighborhood_id', $neighborhoodId) === $n->id)>{{ $n->name }}</option>@endforeach
            </select>
        </div>
    </div>
    <div>
        <label for="{{ $uid }}-line" class="mb-1 block text-sm font-medium">٣. أقرب معلم أو مركز</label>
        <input id="{{ $uid }}-line" name="address_line" value="{{ old('address_line', $line) }}" list="{{ $uid }}-centers" placeholder="مثال: بجوار مسجد ... أو مركز ..." class="w-full">
        <datalist id="{{ $uid }}-centers">@foreach ($centers as $c)<option value="{{ $c->name }}">@endforeach</datalist>
    </div>
</div>
<script>
(function () {
    var root = document.querySelector('[data-address="{{ $uid }}"]');
    var city = root.querySelector('select[name=city_id]'), nbh = root.querySelector('select[name=neighborhood_id]');
    function filter() {
        Array.prototype.forEach.call(nbh.options, function (o) {
            if (!o.value) return;
            var show = !city.value || o.dataset.parent === city.value;
            o.hidden = !show; o.disabled = !show;
            if (!show && o.selected) nbh.value = '';
        });
    }
    city.addEventListener('change', filter);
    filter();
})();
</script>
