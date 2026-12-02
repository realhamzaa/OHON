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
    public const LEVELS = ['governorate' => 'محافظة', 'city' => 'مدينة', 'camp' => 'مخيم', 'neighborhood' => 'حي', 'community' => 'تجمع', 'other' => 'مستوى آخر'];

    public function index(Request $r)
    {
        $org = $this->allow($r, 'geo.manage');
        $areas = Area::where('organization_id', $org)->with(['parent', 'centers'])->orderBy('name')->get();

        return view('admin.geo.index', [
            'centers' => Center::where('organization_id', $org)->orderBy('code')->get(),
            'areas' => $areas,
            'levels' => self::LEVELS,
        ]);
    }

    public function storeCenter(Request $r)
    {
        $org = $this->allow($r, 'geo.manage');
        $data = $this->validateAr($r, [
            'name' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:50', Rule::unique('centers', 'code')->where('organization_id', $org)],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:500'],
        ], ['name' => 'اسم المركز', 'code' => 'رمز المركز', 'phone' => 'الهاتف', 'address' => 'العنوان']);
        Center::create($data + ['organization_id' => $org]);

        return back()->with('ok', 'تمت إضافة المركز.');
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
            'level' => ['required', 'in:'.implode(',', array_keys(self::LEVELS))],
            'custom_level' => ['nullable', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:150'],
            'code' => ['required', 'string', 'max:50', Rule::unique('areas', 'code')->where('organization_id', $org)],
            'parent_id' => ['nullable', 'uuid', Rule::exists('areas', 'id')->where('organization_id', $org)],
        ], ['level' => 'المستوى', 'custom_level' => 'اسم المستوى', 'name' => 'اسم المنطقة', 'code' => 'رمز المنطقة', 'parent_id' => 'المنطقة الأم']);

        $level = $data['level'] === 'other' && ! empty($data['custom_level']) ? $data['custom_level'] : $data['level'];
        $svc->create($org, $level, $data['name'], $data['code'], $data['parent_id'] ?? null);

        return back()->with('ok', 'تمت إضافة المنطقة.');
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
