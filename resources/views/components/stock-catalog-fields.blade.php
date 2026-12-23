@props(['item'=>null])
<x-field name="name_en" :id="'item-en-'.($item?->id ?? 'new')" :label="__('الاسم بالإنجليزية')" :value="$item?->name_en" dir="ltr" />
<x-field name="category" :id="'item-category-'.($item?->id ?? 'new')" :label="__('تصنيف الصنف')" :value="$item?->category" />
<x-field name="description" :id="'item-description-'.($item?->id ?? 'new')" :label="__('الوصف')" :value="$item?->description" />
<x-field name="specifications" :id="'item-specification-'.($item?->id ?? 'new')" :label="__('المواصفات')" :value="$item?->specifications" />
