<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Core\Models\Center;
use App\Modules\Geo\Models\Area;
use App\Modules\Geo\Services\AreaService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Centers and geographic areas of the organization. */
class GeoController extends AdminController
{
    public const LEVELS = AreaService::LEVELS;

    public function index(Request $r, AreaService $geo)
    {
        $org = $this->allow($r, 'geo.manage');
        $filters = $r->validate(['level'=>'nullable|string|max:50','q'=>'nullable|string|max:150','status'=>'nullable|in:active,inactive','center_area'=>'nullable|uuid']);
        $areas = Area::where('organization_id', $org)->with(['parent','centers','mergedInto'])
            ->withCount('children')->orderBy('display_order')->orderBy('name')->orderBy('id')->get()->keyBy('id');
        $searching = !empty(array_filter(\Illuminate\Support\Arr::only($filters,['q','level','status'])));
        $visible = $areas;
        if ($searching) {
            $matched = $areas->filter(fn ($area) => (!isset($filters['level']) || $area->level === $filters['level'])
                && (!isset($filters['status']) || $area->is_active === ($filters['status'] === 'active'))
                && (!isset($filters['q']) || mb_stripos($area->name.' '.$area->name_en.' '.$area->code, $filters['q']) !== false));
            $visible = $matched;
            foreach ($matched as $area) {
                for ($next = $area->parent_id; $next && !$visible->has($next); $next = $areas->get($next)?->parent_id) {
                    if ($areas->has($next)) {
                        $visible->put($next, $areas->get($next));
                    }
                }
            }
        }
        $areaOptions = Area::where('organization_id', $org)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'name_en', 'level']);

        return view('admin.geo.index', [
            'centers' => Center::where('organization_id', $org)->with('area')->orderBy('code')->get(),
            'centerCards' => Center::where('organization_id', $org)->with('area')
                ->when(isset($filters['center_area']), fn ($query) => $query->where('area_id', $filters['center_area']))
                ->orderBy('name')->get()->groupBy('area_id'),
            'children' => $visible->groupBy('parent_id'),
            'geoNodes' => app(\App\Modules\Geo\Services\AddressService::class)->tree($org),
            'searching' => $searching,
            'areaOptions' => $areaOptions,
            'levels' => collect($geo->levels($org))->map(fn ($level) => app()->isLocale('en') ? ($level['name_en'] ?? __($level['name'])) : $level['name']),
        ]);
    }

    public function storeCenter(Request $r)
    {
        $org = $this->allow($r, 'geo.manage');
        $data = $this->validateAr($r, [
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:50', Rule::unique('centers', 'code')->where('organization_id', $org)],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:500'],
            'geo_path' => 'required|array|max:50', 'geo_path.*' => 'nullable|uuid',
        ], ['name' => 'اسم المركز', 'code' => 'رمز المركز', 'phone' => 'الهاتف', 'address' => 'العنوان']);
        $data['area_id'] = $this->centerArea($r, $org);
        unset($data['geo_path']);
        \Illuminate\Support\Facades\DB::transaction(fn () => Center::create([
            'code' => $data['code'] ?? app(\App\Modules\Core\Services\PublicReference::class)->next($org, 'center'),
        ] + $data + ['organization_id' => $org]));

        return back()->with('ok', 'تمت إضافة المركز.');
    }

    private function centerArea(Request $request, string $org): string
    {
        $path = $request->validate(['geo_path'=>'required|array|max:50','geo_path.*'=>'nullable|uuid'])['geo_path'];
        $area = app(\App\Modules\Geo\Services\AddressService::class)->resolvePath($org, $path);

        return $area?->id ?? throw \Illuminate\Validation\ValidationException::withMessages(['geo_path'=>__('اختر موقع المركز.')]);
    }

    public function updateCenter(Request $request, Center $center)
    {
        $org = $this->allow($request, 'geo.manage');
        $this->own($request, $center);
        $data = $request->validate(['name'=>'required|string|max:150','phone'=>'nullable|string|max:30','address'=>'nullable|string|max:500']);
        $center->update($data + ['area_id'=>$this->centerArea($request,$org)]);

        return back()->with('ok','تم حفظ إعدادات المركز.');
    }

    public function reorder(Request $request, Area $area)
    {
        $org=$this->allow($request,'geo.manage');
        $this->own($request,$area);
        $direction=$request->validate(['direction'=>'required|in:up,down'])['direction'];
        \Illuminate\Support\Facades\DB::transaction(function () use ($org,$area,$direction) {
            \App\Modules\Core\Models\Organization::whereKey($org)->lockForUpdate()->firstOrFail();
            $current=Area::whereKey($area->id)->firstOrFail();
            $siblings=Area::where('organization_id',$org)->where('parent_id',$current->parent_id)
                ->orderBy('display_order')->orderBy('name')->orderBy('id')->pluck('id')->all();
            $index=array_search($area->id,$siblings,true);
            $next=$index+($direction==='up' ? -1 : 1);
            if (isset($siblings[$next])) {
                [$siblings[$index],$siblings[$next]]=[$siblings[$next],$siblings[$index]];
                foreach ($siblings as $position=>$id) {
                    Area::whereKey($id)->update(['display_order'=>$position]);
                }
            }
        });

        return back();
    }

    public function toggleCenter(Request $r, Center $center)
    {
        $this->allow($r, 'geo.manage');
        $this->own($r, $center)->update(['is_active' => ! $center->is_active]);

        return back()->with('ok', 'تم تحديث حالة المركز.');
    }

    public function storeArea(Request $r, AreaService $svc)
    {
        $org = $this->allow($r, 'geo.manage');
        $data = $this->validateAr($r, [
            'level' => ['required', Rule::in(array_keys($svc->levels($org)))],
            'custom_level' => ['nullable', 'string', 'max:50'],
            'name_en' => 'nullable|string|max:150',
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:50', Rule::unique('areas', 'code')->where('organization_id', $org)],
            'parent_id' => ['nullable', 'uuid', Rule::exists('areas', 'id')->where('organization_id', $org)->where('is_active', true)],
        ], ['level' => 'المستوى', 'custom_level' => 'اسم المستوى', 'name' => 'اسم المنطقة', 'code' => 'رمز المنطقة', 'parent_id' => 'المنطقة الأم']);

        $level = $data['level'] === 'other' && ! empty($data['custom_level']) ? $data['custom_level'] : $data['level'];
        $data['level'] = $level;
        unset($data['custom_level']);
        if (empty($data['code'])) {
            unset($data['code']);
        }
        $svc->save($org, $data);

        return back()->with('ok', 'تمت إضافة المنطقة.');
    }

    public function updateArea(Request $r, Area $area, AreaService $svc)
    {
        $this->allow($r, 'geo.manage');
        $this->own($r, $area);
        $data = $this->validateAr($r, [
            'name' => 'required|string|max:150',
            'name_en' => 'nullable|string|max:150',
            'level' => ['required', Rule::in(array_keys($svc->levels($area->organization_id)))],
            'parent_id' => 'sometimes|nullable|uuid',
            'is_active' => 'required|boolean',
        ]);
        abort_if($area->merged_into_id && $data['is_active'], 422, 'المنطقة المدمجة تبقى غير نشطة.');
        $svc->save($area->organization_id, $data, $area);

        return back()->with('ok', 'تم تحديث بيانات المنطقة.');
    }

    public function saveLevel(Request $request, AreaService $geo)
    {
        $org = $this->allow($request, 'geo.manage');
        $data = $request->validate([
            'key' => ['nullable', 'regex:/^[a-z][a-z0-9_]{0,49}$/'],
            'name' => 'required|string|max:150', 'name_en' => 'nullable|string|max:150',
            'parent_level' => ['nullable', Rule::in(array_keys($geo->levels($org)))],
        ]);
        $geo->saveLevel($org, $data);

        return back()->with('ok', 'تم حفظ المستوى الجغرافي.');
    }

    public function mergeArea(Request $r, Area $area, AreaService $service)
    {
        $org = $this->allow($r, 'geo.manage');
        $this->own($r, $area);
        $data = $r->validate(['target_id' => ['required', 'uuid']]);
        $target = Area::where('organization_id', $org)->findOrFail($data['target_id']);
        $service->merge($org, $area, $target, $r->user());

        return back()->with('ok', 'تم دمج المنطقة مع إبقاء مراجعها التاريخية.');
    }

    public function mapCenter(Request $r, Area $area, AreaService $svc)
    {
        $org = $this->allow($r, 'geo.manage');
        $this->own($r, $area);
        $data = $this->validateAr($r, ['center_id' => ['required', 'uuid', Rule::exists('centers', 'id')->where('organization_id', $org)]], ['center_id' => 'المركز']);
        $svc->mapCenter($area, Center::findOrFail($data['center_id']), $r->boolean('is_default'));

        return back()->with('ok', 'تم ربط المنطقة بالمركز.');
    }
}
