<details class="rounded border p-3">
    <summary>{{ __('خطة أصناف المخزون') }}</summary>
    <p class="my-2 text-sm">{{ __('اختر أصنافًا موجودة وحدد الكمية المخططة وعدد وحدات الصنف لكل وحدة مساعدة.') }}</p>
    @for ($index=0;$index<8;$index++)
        <div class="mb-2 grid gap-2 sm:grid-cols-3">
            <x-select :name="'stock_plan['.$index.'][stock_item_id]'" :label="__('الصنف')" :options="$stockCatalog->mapWithKeys(fn ($stock)=>[$stock->id=>(app()->isLocale('en') ? ($stock->name_en ?: $stock->name) : $stock->name).' · '.$stock->unit])" :placeholder="__('اختر')" />
            <x-field :name="'stock_plan['.$index.'][planned_quantity]'" type="number" min="0.01" step="0.01" :label="__('الكمية المخططة')" />
            <x-field :name="'stock_plan['.$index.'][units_per_entitlement]'" type="number" min="0.01" step="0.01" :label="__('وحدات الصنف لكل وحدة مساعدة')" value="1" />
        </div>
    @endfor
</details>
