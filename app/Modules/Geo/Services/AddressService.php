<?php

namespace App\Modules\Geo\Services;

use App\Modules\Geo\Models\Area;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Three-level address on top of the area hierarchy:
 *  1. city / region (area of level "city"), 2. neighborhood (a child area), 3. nearest landmark or center (free text).
 * The stored area_id is the most specific area chosen, so center inheritance and address history keep working.
 */
class AddressService
{
    /** @return array{cities: \Illuminate\Support\Collection, neighborhoods: \Illuminate\Support\Collection} */
    public function options(string $org): array
    {
        $all = Area::where('organization_id', $org)->where('is_active', true)->orderBy('name')->get();
        $cities = $all->where('level', 'city')->values();
        if ($cities->isEmpty()) {
            $cities = $all->whereNull('parent_id')->values();
        }
        $cityIds = $cities->pluck('id')->all();

        return ['cities' => $cities, 'neighborhoods' => $all->whereIn('parent_id', $cityIds)->values()];
    }

    public function tree(string $org): \Illuminate\Support\Collection
    {
        $areas = Area::where('organization_id', $org)->where('is_active', true)->whereNull('merged_into_id')
            ->orderBy('name')->orderBy('id')->get()->groupBy(fn ($area) => $area->parent_id ?? '');
        $labels = app(AreaService::class)->levels($org);
        $nodes = collect();
        $stack = [['', 1]];
        while ($stack) {
            [$parent, $depth] = array_pop($stack);
            foreach ($areas->get($parent, []) as $area) {
                $label = $labels[$area->level] ?? ['name' => $area->level];
                $nodes->push(['id' => $area->id, 'parent' => $parent, 'depth' => $depth, 'name' => $area->displayName(),
                    'level' => app()->isLocale('en') ? ($label['name_en'] ?? __($label['name'])) : $label['name']]);
                $stack[] = [$area->id, $depth + 1];
            }
        }

        return $nodes;
    }

    public function path(string $org, ?string $id, bool $activeOnly = true): array
    {
        $path = [];
        while ($id && ! in_array($id, $path, true)) {
            $area = Area::where('organization_id', $org)->find($id);
            if (!$area || ($activeOnly && (!$area->is_active || $area->merged_into_id))) {
                return [];
            }
            $path[] = $id;
            $id = $area->parent_id;
        }

        return $id === null ? array_reverse($path) : [];
    }

    public function resolvePath(string $org, array $input, string $field = 'geo_path'): ?Area
    {
        $path = array_values(array_filter($input, fn ($value) => $value !== null && $value !== ''));
        if (!$path) {
            return null;
        }
        $leaf = end($path);
        if (!is_string($leaf) || !\Illuminate\Support\Str::isUuid($leaf) || $this->path($org, $leaf) !== $path) {
            throw ValidationException::withMessages([$field => __('اختر موقعًا نشطًا من التسلسل الجغرافي الصحيح.')]);
        }

        return Area::where('organization_id', $org)->findOrFail($leaf);
    }

    /** Pick the stored area from the form: neighborhood, else city, else a legacy single area_id. */
    public function resolveArea(string $org, ?string $cityId, ?string $neighborhoodId, ?string $areaId = null): ?Area
    {
        $find = fn (?string $id) => $id ? Area::where('organization_id', $org)->find($id) : null;

        if ($neighborhoodId) {
            $n = $find($neighborhoodId);
            if (! $n) {
                throw ValidationException::withMessages(['neighborhood_id' => 'الحي غير موجود.']);
            }
            if ($cityId && $n->parent_id !== $cityId) {
                throw ValidationException::withMessages(['neighborhood_id' => 'هذا الحي لا يتبع المدينة المختارة.']);
            }

            return $n;
        }
        if ($cityId) {
            return $find($cityId) ?? throw ValidationException::withMessages(['city_id' => 'المدينة غير موجودة.']);
        }

        return $find($areaId);
    }

    /** @return array{city: ?string, neighborhood: ?string} names */
    public function parts(?string $areaId): array
    {
        if (! $areaId) {
            return ['city' => null, 'neighborhood' => null];
        }
        $nodes = [];
        for ($a = Area::find($areaId), $i = 0; $a && $i < 8; $a = $a->parent_id ? Area::find($a->parent_id) : null, $i++) {
            $nodes[] = $a;
        }
        if (! $nodes) {
            return ['city' => null, 'neighborhood' => null];
        }
        foreach ($nodes as $idx => $n) {
            if ($n->level === 'city') {
                return ['city' => $n->displayName(), 'neighborhood' => $idx > 0 ? $nodes[$idx - 1]->displayName() : null];
            }
        }

        return ['city' => $nodes[0]->displayName(), 'neighborhood' => null];
    }

    /** Display the saved hierarchy and the optional detailed address. */
    public function label(?string $areaId, ?string $landmark): string
    {
        $area = $areaId ? Area::find($areaId) : null;
        $path = $area ? $this->path($area->organization_id, $area->id, activeOnly: false) : [];
        $locations = Area::whereKey($path)->get()->keyBy('id');
        $parts = array_map(fn ($id) => $locations->get($id)?->displayName(), $path);
        if (!$parts && $area) {
            $parts[] = $area->displayName();
        }
        $parts[] = trim((string) $landmark);

        return implode(' › ', array_filter($parts, fn ($value) => $value !== null && $value !== ''));
    }

    /** Names typed in a file: returns [area|null, error|null]. */
    public function resolveByNames(string $org, ?string $city, ?string $neighborhood): array
    {
        $city = trim((string) $city);
        $neighborhood = trim((string) $neighborhood);
        if ($city === '') {
            return [null, $neighborhood !== '' ? 'الحي مكتوب بدون مدينة.' : null];
        }
        $c = Area::where('organization_id', $org)->where('name', $city)->whereIn('level', ['city', 'governorate', 'camp', 'community', 'other'])->first();
        if (! $c) {
            return [null, "المدينة «{$city}» غير موجودة في المناطق."];
        }
        if ($neighborhood === '') {
            return [$c, null];
        }
        $n = Area::where('organization_id', $org)->where('parent_id', $c->id)->where('name', $neighborhood)->first();

        return $n ? [$n, null] : [null, "الحي «{$neighborhood}» غير موجود ضمن «{$city}»."];
    }

    /** beneficiary_id => ['city','neighborhood','landmark'] for current addresses of the organization (own address, else household). */
    public function effectiveMap(string $org, ?array $beneficiaryIds = null): array
    {
        $areas = Area::where('organization_id', $org)->get(['id', 'name', 'level', 'parent_id'])->keyBy('id');
        $partsOf = function (?string $id) use ($areas) {
            $nodes = [];
            for ($a = $areas->get($id), $i = 0; $a && $i < 8; $a = $a->parent_id ? $areas->get($a->parent_id) : null, $i++) {
                $nodes[] = $a;
            }
            foreach ($nodes as $idx => $n) {
                if ($n->level === 'city') {
                    return [$n->name, $idx > 0 ? $nodes[$idx - 1]->name : ''];
                }
            }

            return [$nodes[0]->name ?? '', ''];
        };

        $house = DB::table('household_members')->join('household_addresses', 'household_addresses.household_id', '=', 'household_members.household_id')
            ->where('household_members.organization_id', $org)->whereNull('household_members.left_at')->whereNull('household_addresses.valid_to')
            ->when($beneficiaryIds !== null, fn ($query) => $query->whereIn('household_members.beneficiary_id', $beneficiaryIds))
            ->get(['household_members.beneficiary_id as b', 'household_addresses.area_id as a', 'household_addresses.address_line as l'])->keyBy('b');
        $map = [];
        foreach ($house as $b => $row) {
            [$c, $n] = $partsOf($row->a);
            $map[$b] = ['city' => $c, 'neighborhood' => $n, 'landmark' => (string) $row->l];
        }
        foreach (DB::table('beneficiaries')->where('organization_id', $org)->when($beneficiaryIds !== null, fn ($query) => $query->whereIn('id', $beneficiaryIds))->where(fn ($q) => $q->whereNotNull('override_area_id')->orWhereNotNull('override_address_line'))
            ->get(['id', 'override_area_id as a', 'override_address_line as l']) as $row) {
            [$c, $n] = $partsOf($row->a);
            $map[$row->id] = ['city' => $c, 'neighborhood' => $n, 'landmark' => (string) $row->l];
        }

        return $map;
    }
}
